<?php

namespace App\Command;

use App\Rates\OzonRatesSource;
use App\Rates\RatesImporter;
use App\Rates\WbRatesSource;
use App\Repository\CommissionSubjectRepository;
use App\Service\IndexNow;
use App\Service\LlmsTxt;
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
        private readonly LlmsTxt $llms,
        private readonly IndexNow $indexNow,
        #[Autowire('%env(WB_RATES_URL)%')]
        private readonly string $wbUrl,
        #[Autowire('%env(OZON_RATES_URL)%')]
        private readonly string $ozonUrl,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('only', null, InputOption::VALUE_REQUIRED, 'wb or ozon')
            ->addOption('wb-url', null, InputOption::VALUE_REQUIRED, 'Wildberries JSON or CSV URLs instead of WB_RATES_URL')
            ->addOption('ozon-file', null, InputOption::VALUE_REQUIRED, 'Ozon .xlsx paths or URLs instead of the discovered one')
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
            $urls = $this->locations($input->getOption('wb-url') ?: $this->wbUrl);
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
            $failed = !$this->importOzon($output, $input->getOption('ozon-file'), $force, $dryRun) || $failed;
        }

        if (!$dryRun) {
            $path = $this->projectDir.'/public/llms.txt';
            if (file_put_contents($path, $this->llms->build()) === false) {
                $output->writeln('<error>llms.txt: cannot write '.$path.'</error>');
                $failed = true;
            } else {
                $output->writeln('llms.txt: updated');
            }

            if (!$failed && $this->indexNow->enabled()) {
                try {
                    foreach ($this->indexNow->submit($this->indexNow->urls()) as $result) {
                        if ($result['error'] !== null) {
                            $output->writeln(sprintf('<comment>indexnow: %d URLs rejected (HTTP %d): %s</comment>', $result['count'], $result['status'], $result['error']));
                        } else {
                            $output->writeln(sprintf('indexnow: submitted %d URLs (HTTP %d)', $result['count'], $result['status']));
                        }
                    }
                } catch (\Throwable $e) {
                    $output->writeln('<comment>indexnow: '.$e->getMessage().'</comment>');
                }
            }
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }

    private function importOzon(OutputInterface $output, ?string $file, bool $force, bool $dryRun): bool
    {
        $locations = $file ? $this->locations($file) : [];
        if (!$file) {
            $discovered = $this->ozon->discover();
            if ($discovered === null) {
                $output->writeln('ozon: the knowledge base page is not reachable, using OZON_RATES_URL');
            } else {
                $locations[] = $discovered;
            }
            array_push($locations, ...$this->locations($this->ozonUrl));
            $locations = array_values(array_unique($locations));
        }
        if (!$locations) {
            $output->writeln('<error>ozon: OZON_RATES_URL is empty.</error>');

            return false;
        }

        $loaded = false;
        foreach ($locations as $position => $location) {
            if ($position > 0 && isset($this->subjects->sources()['ozon'])) {
                $output->writeln('ozon: keeping the rates already loaded instead of a fallback source');
                break;
            }
            if ($this->importOne($output, 'ozon', fn () => $this->ozon->load($location), $force, $dryRun)) {
                $loaded = true;
                break;
            }
        }

        return $loaded;
    }

    /**
     * @return list<string>
     */
    private function locations(string $value): array
    {
        return preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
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
