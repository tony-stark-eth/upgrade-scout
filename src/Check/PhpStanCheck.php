<?php

declare(strict_types=1);

namespace UpgradeScout\Check;

use UpgradeScout\Process\CommandRunner;
use UpgradeScout\Scan\Check;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\ScanContext;
use UpgradeScout\Scan\Table;
use UpgradeScout\Scan\Tool;
use UpgradeScout\Support\ArrayReader;
use UpgradeScout\Support\Counter;

/**
 * Measures the PHPStan "level ladder" and, in the first run only, deprecated usages and dead code.
 * The extra rules do not depend on the level, so running them once keeps the scan fast.
 */
final readonly class PhpStanCheck implements Check
{
    private const string TITLE = 'PHPStan';

    public function __construct(
        private CommandRunner $runner,
    ) {
    }

    public function name(): string
    {
        return 'phpstan';
    }

    public function run(ScanContext $context): CheckResult
    {
        $ladder = [];
        $deprecations = new Counter();
        $deadCode = new Counter();
        $topIdentifiers = new Counter();
        $topFiles = new Counter();
        $lastLevel = null;
        $failures = [];

        foreach ($context->phpstanLevels as $index => $level) {
            $config = $context->writeWorkFile(
                sprintf('phpstan-%s.neon', $level),
                $this->config($context, $level, withExtras: $index === 0),
            );

            $result = $this->runner->run(
                [$context->bin(Tool::PhpStan), 'analyse', '--configuration=' . $config, '--error-format=json', '--no-progress'],
                $context->workDir,
                $context->timeoutSeconds,
            );
            $context->saveRaw(sprintf('phpstan-level-%s.json', $level), $result->payloadFrom('{'));

            $report = ArrayReader::fromJson($result->payloadFrom('{'));
            if ($report->isEmpty()) {
                $failures[] = sprintf(
                    'Level %s: %s',
                    $level,
                    $result->failureReason(),
                );

                continue;
            }

            $core = new Counter();
            $files = new Counter();
            foreach ($report->child('files')->map() as $file => $entry) {
                foreach ($entry->children('messages') as $message) {
                    $identifier = $message->string('identifier', 'unknown');
                    if (str_starts_with($identifier, 'shipmonk.dead')) {
                        $deadCode->add($identifier);
                    } elseif (str_contains($identifier, 'deprecated')) {
                        $deprecations->add($identifier);
                    } else {
                        $core->add($identifier);
                        $files->add($context->project->relative($file));
                    }
                }
            }

            $ladder[] = [$level, $core->total(), $files->distinct(), count($report->strings('errors'))];
            $topIdentifiers = $core;
            if ($index === 0) {
                $topFiles = $files;
            }

            $lastLevel = $level;
        }

        if ($ladder === []) {
            return CheckResult::failed($this->name(), self::TITLE, 'PHPStan produced no result. ' . implode(' | ', $failures));
        }

        $lowest = $ladder[0];
        $highest = $ladder[count($ladder) - 1];

        $hints = [];
        // Only the low levels report plain defects. Higher levels mostly report missing types.
        if ($lowest[1] > 0 && in_array($lowest[0], ['0', '1', '2'], true)) {
            $hints[] = sprintf(
                'PHPStan level %s already reports %d errors in %d files. At this level they are mostly real defects '
                . '(unknown classes, methods, variables): triage them first.',
                $lowest[0],
                $lowest[1],
                $lowest[2],
            );
        }

        if ($deprecations->total() > 0) {
            $hints[] = sprintf(
                '%d usages of deprecated code block the next dependency upgrade. They are the upgrade backlog.',
                $deprecations->total(),
            );
        }

        $tables = [
            new Table('Level ladder', ['Level', 'Errors', 'Files with errors', 'Tool errors'], $ladder),
            new Table(
                sprintf('Most frequent error types at level %s', (string) $lastLevel),
                ['Identifier', 'Count'],
                $this->rows($topIdentifiers->top(12)),
            ),
            new Table(
                sprintf('Files with most errors at level %s', $lowest[0]),
                ['File', 'Errors'],
                $this->rows($topFiles->top(10)),
            ),
        ];
        if ($deprecations->total() > 0) {
            $tables[] = new Table('Deprecated usages', ['Identifier', 'Count'], $this->rows($deprecations->top(12)));
        }

        return new CheckResult(
            $this->name(),
            self::TITLE,
            $failures === [] ? CheckStatus::Ok : CheckStatus::Failed,
            sprintf(
                'Level %s: %d errors. Level %s: %d errors. %d deprecated usages, %d dead-code candidates.%s',
                $lowest[0],
                $lowest[1],
                $highest[0],
                $highest[1],
                $deprecations->total(),
                $deadCode->total(),
                $failures === [] ? '' : ' Failed runs: ' . implode(' | ', $failures),
            ),
            [
                'errors_lowest_level' => $lowest[1],
                'errors_highest_level' => $highest[1],
                'deprecated_usages' => $deprecations->total(),
                'dead_code_candidates' => $deadCode->total(),
            ],
            $tables,
            $hints,
        );
    }

    private function config(ScanContext $context, string $level, bool $withExtras): string
    {
        $project = $context->project;
        $lines = [];

        if ($withExtras) {
            $lines[] = 'includes:';
            $lines[] = '    - ' . $this->quote($context->toolFile(Tool::PhpStan, 'phpstan/phpstan-deprecation-rules/rules.neon'));
            $lines[] = '    - ' . $this->quote($context->toolFile(Tool::PhpStan, 'shipmonk/dead-code-detector/rules.neon'));
        }

        $lines[] = 'parameters:';
        $lines[] = '    level: ' . $level;
        $lines[] = '    tmpDir: ' . $this->quote($context->workDir . '/phpstan-cache');
        $lines[] = '    reportUnmatchedIgnoredErrors: false';
        if ($project->phpVersionId() !== null) {
            $lines[] = '    phpVersion: ' . $project->phpVersionId();
        }

        $lines[] = '    paths:';
        foreach ($project->sourceDirs as $dir) {
            $lines[] = '        - ' . $this->quote($dir);
        }

        if ($project->excludeDirs !== []) {
            $lines[] = '    excludePaths:';
            $lines[] = '        analyse:';
            foreach ($project->excludeDirs as $dir) {
                $lines[] = '            - ' . $this->quote($dir);
            }
        }

        // Static reflection only: the project's own autoloader is never executed.
        $lines[] = '    composerAutoloaderProjectPaths:';
        $lines[] = '        - ' . $this->quote($project->root);
        if (is_dir($project->root . '/vendor')) {
            $lines[] = '    scanDirectories:';
            $lines[] = '        - ' . $this->quote($project->root . '/vendor');
        }

        return implode("\n", $lines) . "\n";
    }

    private function quote(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }

    /**
     * @param array<string, int> $counts
     *
     * @return list<list<string|int>>
     */
    private function rows(array $counts): array
    {
        $rows = [];
        foreach ($counts as $key => $count) {
            $rows[] = [$key, $count];
        }

        return $rows;
    }
}
