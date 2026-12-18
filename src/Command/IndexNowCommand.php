<?php

namespace App\Command;

use App\Service\IndexNow;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:indexnow:ping', description: 'Submits site URLs to IndexNow (Bing, Yandex and others)')]
final class IndexNowCommand extends Command
{
    public function __construct(private readonly IndexNow $indexNow)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('all', null, InputOption::VALUE_NONE, 'Include every subject and product type page from the sitemap')
            ->addOption('url', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Specific URLs instead of the default set');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->indexNow->enabled()) {
            $output->writeln('<error>indexnow: INDEXNOW_KEY or SITE_URL is empty.</error>');

            return Command::FAILURE;
        }

        $urls = $input->getOption('url');
        $urls = $urls ? array_values(array_map('strval', $urls)) : $this->indexNow->urls((bool) $input->getOption('all'));

        try {
            $results = $this->indexNow->submit($urls);
        } catch (\Throwable $e) {
            $output->writeln('<error>indexnow: '.$e->getMessage().'</error>');

            return Command::FAILURE;
        }

        $failed = false;
        foreach ($results as $result) {
            if ($result['error'] !== null) {
                $failed = true;
                $output->writeln(sprintf('<error>indexnow: %d URLs rejected (HTTP %d): %s</error>', $result['count'], $result['status'], $result['error']));
            } else {
                $output->writeln(sprintf('indexnow: submitted %d URLs (HTTP %d)', $result['count'], $result['status']));
            }
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
