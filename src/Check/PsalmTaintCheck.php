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
 * Follows user input to dangerous sinks (SQL, HTML, shell, file paths).
 */
final readonly class PsalmTaintCheck implements Check
{
    private const string TITLE = 'Psalm taint analysis';

    public function __construct(
        private CommandRunner $runner,
    ) {
    }

    public function name(): string
    {
        return 'psalm-taint';
    }

    public function run(ScanContext $context): CheckResult
    {
        $project = $context->project;
        if (! is_file($project->root . '/vendor/autoload.php')) {
            return CheckResult::skipped($this->name(), self::TITLE, 'Psalm needs the installed `vendor/` directory of the project.');
        }

        $config = $context->writeWorkFile('psalm.xml', $this->config($context));
        $result = $this->runner->run(
            [
                $context->bin(Tool::Psalm),
                '--config=' . $config,
                '--root=' . $project->root,
                '--taint-analysis',
                '--output-format=json',
                '--no-progress',
                '--no-cache',
            ],
            $project->root,
            $context->timeoutSeconds,
        );
        $payload = $result->payloadFrom('[');
        $context->saveRaw('psalm-taint.json', $payload);

        if ($payload === '' || $result->timedOut) {
            return CheckResult::failed(
                $this->name(),
                self::TITLE,
                'Psalm produced no result: ' . $result->failureReason(),
            );
        }

        $types = new Counter();
        $findings = [];
        foreach (ArrayReader::fromJson($payload)->items() as $issue) {
            if (! str_starts_with($issue->string('type'), 'Tainted')) {
                continue;
            }

            $types->add($issue->string('type'));
            $findings[] = [
                $issue->string('type'),
                sprintf('%s:%d', $issue->string('file_name'), $issue->int('line_from')),
                $issue->string('message'),
            ];
        }

        $typeRows = [];
        foreach ($types->top() as $type => $count) {
            $typeRows[] = [$type, $count];
        }

        $hints = [];
        if ($findings !== []) {
            $hints[] = sprintf(
                'Psalm traces user input into %d dangerous sinks (%s). Fix or isolate them before any refactoring: '
                . 'moving vulnerable code around makes the review harder.',
                count($findings),
                implode(', ', array_keys($types->top(4))),
            );
        }

        return new CheckResult(
            $this->name(),
            self::TITLE,
            CheckStatus::Ok,
            sprintf('%d tainted data flows of %d types.', count($findings), $types->distinct()),
            [
                'tainted_flows' => count($findings),
                'taint_types' => $types->distinct(),
            ],
            [
                new Table('Findings by type', ['Type', 'Count'], $typeRows),
                new Table('First findings', ['Type', 'Location', 'Message'], array_slice($findings, 0, 25)),
            ],
            $hints,
        );
    }

    private function config(ScanContext $context): string
    {
        $project = $context->project;
        $directories = '';
        foreach ($project->sourceDirs as $dir) {
            $directories .= sprintf("        <directory name=\"%s\" />\n", htmlspecialchars($dir, ENT_XML1 | ENT_QUOTES));
        }

        $ignored = '';
        foreach ([$project->root . '/vendor', ...$project->excludeDirs] as $dir) {
            $ignored .= sprintf("            <directory name=\"%s\" />\n", htmlspecialchars($dir, ENT_XML1 | ENT_QUOTES));
        }

        $cache = htmlspecialchars($context->workDir . '/psalm-cache', ENT_XML1 | ENT_QUOTES);

        return <<<XML
            <?xml version="1.0"?>
            <psalm
                errorLevel="8"
                resolveFromConfigFile="false"
                findUnusedCode="false"
                findUnusedBaselineEntry="false"
                cacheDirectory="{$cache}"
                xmlns="https://getpsalm.org/schema/config"
            >
                <projectFiles>
            {$directories}        <ignoreFiles allowMissingFiles="true">
            {$ignored}        </ignoreFiles>
                </projectFiles>
            </psalm>

            XML;
    }
}
