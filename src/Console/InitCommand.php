<?php

declare(strict_types=1);

namespace UpgradeScout\Console;

use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use UpgradeScout\Kit\KitGenerator;
use UpgradeScout\Kit\KitOptions;
use UpgradeScout\Pattern\PatternScanner;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Project\ProjectInspector;

#[AsCommand(
    name: 'init',
    description: 'Write the two-zone starter kit (legacy zone with baseline, strict new zone, gates, agent rules) for a project.',
)]
final class InitCommand extends Command
{
    public function __construct(
        private readonly ProjectInspector $inspector,
        private readonly PatternScanner $patternScanner,
        private readonly KitGenerator $generator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('project', InputArgument::OPTIONAL, 'Path to the project', '/project')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Directory the kit is written to', '/out/kit')
            ->addOption('legacy-dir', null, InputOption::VALUE_REQUIRED, 'Directory of the existing code (default: first PSR-4 directory)')
            ->addOption('new-dir', null, InputOption::VALUE_REQUIRED, 'Directory for new code (default: legacy directory plus the current year)')
            ->addOption('namespace', null, InputOption::VALUE_REQUIRED, 'Namespace shared by both zones (default: first PSR-4 prefix)')
            ->addOption('legacy-level', null, InputOption::VALUE_REQUIRED, 'PHPStan level for the legacy zone', '5')
            ->addOption('max-files', null, InputOption::VALUE_REQUIRED, 'Maximum changed files per merge request', '50')
            ->addOption('min-model', null, InputOption::VALUE_REQUIRED, 'Weakest AI model allowed for refactoring', 'Claude Opus 5.5')
            ->addOption('target-php', null, InputOption::VALUE_REQUIRED, 'PHP version used in the CI templates', '8.5');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $root = realpath(Options::string($input->getArgument('project')));
        if ($root === false || ! is_file($root . '/composer.json')) {
            $io->error('The project path must be a directory with a composer.json.');

            return Command::INVALID;
        }

        $project = $this->inspector->inspect($root);
        [$defaultNamespace, $defaultLegacyDir] = $this->defaults($project);

        $legacyDir = trim(Options::string($input->getOption('legacy-dir')), '/');
        $legacyDir = $legacyDir === '' ? $defaultLegacyDir : $legacyDir;
        $newDir = trim(Options::string($input->getOption('new-dir')), '/');
        $namespace = trim(Options::string($input->getOption('namespace')), '\\');

        if ($legacyDir === '' || ! is_dir($root . '/' . $legacyDir)) {
            $io->error('Could not find the legacy code directory. Pass it with --legacy-dir, relative to the project.');

            return Command::INVALID;
        }

        $options = new KitOptions(
            namespace: $namespace === '' ? $defaultNamespace : $namespace,
            legacyDir: $legacyDir,
            newDir: $newDir === '' ? $legacyDir . new DateTimeImmutable()->format('Y') : $newDir,
            legacyLevel: Options::string($input->getOption('legacy-level')),
            maxChangedFiles: max(1, (int) Options::string($input->getOption('max-files'))),
            minModel: Options::string($input->getOption('min-model')),
            targetPhp: Options::string($input->getOption('target-php')),
        );

        $outputDir = rtrim(Options::string($input->getOption('output')), '/');
        $written = $this->generator->generate($project, $options, $this->patternScanner->scan($project), $outputDir);

        $io->title(sprintf('upgrade-scout: starter kit for %s', $project->name));
        $io->definitionList(
            [
                'Namespace' => $options->namespace,
            ],
            [
                'Legacy zone' => sprintf('%s (PHPStan level %s with baseline)', $options->legacyDir, $options->legacyLevel),
            ],
            [
                'New zone' => sprintf('%s (PHPStan max, no baseline)', $options->newDir),
            ],
            [
                'Merge request limit' => sprintf('%d changed files', $options->maxChangedFiles),
            ],
        );
        $io->listing($written);
        $io->success(sprintf('Kit written to %s. Start with KIT.md. Your project was not changed.', $outputDir));

        return Command::SUCCESS;
    }

    /**
     * @return array{string, string} namespace and legacy directory taken from the first PSR-4 mapping
     */
    private function defaults(ProjectInfo $project): array
    {
        foreach ($project->namespaces as $prefix => $directory) {
            if ($directory !== '' && $directory !== '.') {
                return [trim($prefix, '\\') === '' ? 'App' : trim($prefix, '\\'), $directory];
            }
        }

        $first = $project->sourceDirs[0] ?? $project->root;

        return ['App', $first === $project->root ? '' : $project->relative($first)];
    }
}
