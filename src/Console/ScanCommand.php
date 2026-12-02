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
use Symfony\Component\Filesystem\Filesystem;
use UpgradeScout\Project\ProjectInspector;
use UpgradeScout\Report\MarkdownReport;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\ScanContext;
use UpgradeScout\Scan\Scanner;
use UpgradeScout\Support\ArrayReader;

#[AsCommand(name: 'scan', description: 'Diagnose a legacy PHP project without changing it and write one upgrade report.')]
final class ScanCommand extends Command
{
    public function __construct(
        private readonly Scanner $scanner,
        private readonly ProjectInspector $inspector,
        private readonly MarkdownReport $markdown,
        private readonly string $appDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('project', InputArgument::OPTIONAL, 'Path to the project to scan', '/project')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Directory for the report', '/out')
            ->addOption('work-dir', null, InputOption::VALUE_REQUIRED, 'Scratch directory for generated configs and caches')
            ->addOption('target-php', null, InputOption::VALUE_REQUIRED, 'PHP version the upgrade aims for, e.g. 8.5')
            ->addOption('phpstan-levels', null, InputOption::VALUE_REQUIRED, 'PHPStan levels to measure, lowest first', '0,5,max')
            ->addOption('only', null, InputOption::VALUE_REQUIRED, 'Comma-separated checks to run: ' . implode(', ', $this->scanner->checkNames()))
            ->addOption('timeout', null, InputOption::VALUE_REQUIRED, 'Timeout per tool run in seconds', '1800');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $filesystem = new Filesystem();

        $root = realpath(Options::string($input->getArgument('project')));
        if ($root === false || ! is_file($root . '/composer.json')) {
            $io->error('The project path must be a directory with a composer.json.');

            return Command::INVALID;
        }

        $only = Options::list($input->getOption('only'));
        $unknown = array_diff($only, $this->scanner->checkNames());
        if ($unknown !== []) {
            $io->error(sprintf('Unknown checks: %s.', implode(', ', $unknown)));

            return Command::INVALID;
        }

        $outputDir = rtrim(Options::string($input->getOption('output')), '/');
        $workDir = Options::string($input->getOption('work-dir'));
        $workDir = $workDir === '' ? sys_get_temp_dir() . '/upgrade-scout-' . bin2hex(random_bytes(4)) : rtrim($workDir, '/');
        $filesystem->mkdir([$outputDir, $outputDir . '/raw', $workDir]);

        $today = new DateTimeImmutable('today');
        $targetPhp = Options::string($input->getOption('target-php'));
        $context = new ScanContext(
            project: $this->inspector->inspect($root),
            toolsDir: $this->appDir . '/tools',
            workDir: $workDir,
            rawDir: $outputDir . '/raw',
            targetPhp: $targetPhp === '' ? $this->defaultTargetPhp($today) : $targetPhp,
            phpstanLevels: Options::list($input->getOption('phpstan-levels')),
            timeoutSeconds: max(10, (int) Options::string($input->getOption('timeout'))),
            today: $today,
        );

        $io->title(sprintf('upgrade-scout: %s', $context->project->name));
        $result = $this->scanner->scan(
            $context,
            $only,
            static fn (string $name) => $io->write(sprintf(' %-14s ', $name)),
            static fn (CheckResult $check) => $io->writeln(
                sprintf('<comment>%s</comment> %s (%.1f s)', $check->status->value, $check->summary, $check->seconds),
            ),
        );

        $filesystem->dumpFile($outputDir . '/report.md', $this->markdown->render($result));
        $filesystem->dumpFile(
            $outputDir . '/report.json',
            json_encode($result->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n",
        );

        $io->success(sprintf('Report written to %s/report.md', $outputDir));

        return Command::SUCCESS;
    }

    /**
     * The newest PHP release that is at least one year old: by then the common libraries support it.
     */
    private function defaultTargetPhp(DateTimeImmutable $today): string
    {
        $content = file_get_contents($this->appDir . '/resources/lifecycle.json');
        $cycles = ArrayReader::fromJson($content === false ? '' : $content)->child('products')->children('php');
        $limit = $today->modify('-1 year')->format('Y-m-d');

        foreach ($cycles as $cycle) {
            if ($cycle->string('released') !== '' && $cycle->string('released') <= $limit) {
                return $cycle->string('cycle');
            }
        }

        return '8.4';
    }
}
