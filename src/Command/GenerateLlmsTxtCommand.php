<?php

namespace App\Command;

use App\Service\LlmsTxt;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:llms:txt', description: 'Writes public/llms.txt with the site map for language models')]
final class GenerateLlmsTxtCommand extends Command
{
    public function __construct(
        private readonly LlmsTxt $llms,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $path = $this->projectDir.'/public/llms.txt';
        $content = $this->llms->build();
        if (file_put_contents($path, $content) === false) {
            $output->writeln(sprintf('<error>llms.txt: cannot write %s</error>', $path));

            return Command::FAILURE;
        }

        $output->writeln(sprintf('llms.txt: written %d bytes to %s', strlen($content), $path));

        return Command::SUCCESS;
    }
}
