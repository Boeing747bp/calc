<?php

namespace App\Command;

use App\Rates\OzonRatesSource;
use App\Rates\RatesImporter;
use App\Rates\WbRatesSource;
use App\Repository\CommissionSubjectRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:rates:update', description: 'Loads Wildberries and Ozon commissions by subject into the database')]
final class UpdateRatesCommand extends Command
{
    public function __construct(
        private readonly WbRatesSource $wb,
        private readonly OzonRatesSource $ozon,
        private readonly RatesImporter $importer,
        private readonly CommissionSubjectRepository $subjects,
        #[Autowire('%env(WB_RATES_URL)%')]
        private readonly string $wbUrl,
        #[Autowire('%env(OZON_RATES_URL)%')]
        private readonly string $ozonUrl,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('only', null, InputOption::VALUE_REQUIRED, 'wb or ozon')
            ->addOption('wb-url', null, InputOption::VALUE_REQUIRED, 'Wildberries JSON or CSV URLs instead of WB_RATES_URL')
            ->addOption('ozon-file', null, InputOption::VALUE_REQUIRED, 'Ozon .xlsx path or URL instead of the discovered one')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Import even if nothing changed or many rows disappeared')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Download and check without writing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $only = $input->getOption('only');
        $force = (bool) $input->getOption('force');
        $dryRun = (bool) $input->getOption('dry-run');
        $failed = false;

        if ($only === null || $only === 'wb') {
            $urls = preg_split('/\s+/', trim($input->getOption('wb-url') ?: $this->wbUrl), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $loaded = false;
            foreach ($urls as $position => $url) {
                if ($position > 0 && isset($this->subjects->sources()['wb'])) {
                    $output->writeln('wb: keeping the rates already loaded instead of a fallback source');
                    break;
                }
                if ($this->importOne($output, 'wb', fn () => $this->wb->load($url), $force, $dryRun)) {
                    $loaded = true;
                    break;
                }
            }
            $failed = !$loaded || $failed;
        }

        if ($only === null || $only === 'ozon') {
            $failed = !$this->importOne($output, 'ozon', function () use ($input, $output) {
                $location = $input->getOption('ozon-file');
                if (!$location) {
                    $location = $this->ozon->discover();
                    if ($location === null) {
                        $output->writeln('ozon: the knowledge base page is not reachable, using OZON_RATES_URL');
                        $location = $this->ozonUrl;
                    } elseif ($location !== $this->ozonUrl) {
                        $output->writeln('ozon: found a newer table, consider putting it into OZON_RATES_URL: '.$location);
                    }
                }
                if (!$location) {
                    throw new \RuntimeException('OZON_RATES_URL is empty.');
                }

                return $this->ozon->load($location);
            }, $force, $dryRun) || $failed;
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @param callable(): array{source: string, valid_from: ?string, rows: list<array<string, mixed>>} $load
     */
    private function importOne(OutputInterface $output, string $marketplace, callable $load, bool $force, bool $dryRun): bool
    {
        try {
            $data = $load();
            $result = $this->importer->import($marketplace, $data, $force, $dryRun);
        } catch (\Throwable $e) {
            $output->writeln(sprintf('<error>%s: %s</error>', $marketplace, $e->getMessage()));

            return false;
        }

        $output->writeln(sprintf(
            '%s %s: %s, %d rows in %d categories, valid from %s',
            date('Y-m-d H:i:s'),
            $marketplace,
            $result['status'],
            $result['rows'],
            $result['categories'],
            $data['valid_from'] ?? 'unknown',
        ));

        return true;
    }
}
