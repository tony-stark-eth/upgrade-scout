<?php

declare(strict_types=1);

namespace UpgradeScout\Check;

use SimpleXMLElement;
use Throwable;
use UpgradeScout\Process\CommandRunner;
use UpgradeScout\Scan\Check;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\ScanContext;
use UpgradeScout\Scan\Table;
use UpgradeScout\Scan\Tool;
use UpgradeScout\Support\Counter;

/**
 * Compares what composer.json declares with what the code really uses.
 */
final readonly class DependencyCheck implements Check
{
    private const string TITLE = 'Composer dependencies';

    public function __construct(
        private CommandRunner $runner,
    ) {
    }

    public function name(): string
    {
        return 'dependencies';
    }

    public function run(ScanContext $context): CheckResult
    {
        $project = $context->project;
        if (! $project->hasVendor) {
            return CheckResult::skipped($this->name(), self::TITLE, 'Needs the installed `vendor/` directory of the project.');
        }

        $result = $this->runner->run(
            [
                $context->bin(Tool::DependencyAnalyser),
                '--composer-json',
                $project->root . '/composer.json',
                '--format',
                'junit',
            ],
            $context->workDir,
            $context->timeoutSeconds,
        );
        $payload = $result->payloadFrom('<');
        $context->saveRaw('composer-dependency-analyser.xml', $payload);

        try {
            $xml = new SimpleXMLElement($payload, LIBXML_NOERROR | LIBXML_NOWARNING);
        } catch (Throwable) {
            return CheckResult::failed(
                $this->name(),
                self::TITLE,
                'The dependency analyser produced no result: ' . $result->failureReason(),
            );
        }

        $categories = new Counter();
        $rows = [];
        foreach ($this->elements($xml, '/testsuites/testsuite') as $suite) {
            $category = (string) $suite['name'];
            foreach ($this->elements($suite, 'testcase') as $case) {
                $categories->add($category);
                $failure = $case->failure[0] ?? null;
                $example = $failure === null
                    ? ''
                    : trim(sprintf('%s %s', (string) $failure['message'], $project->relative((string) $failure)));
                $rows[] = [$category, (string) $case['name'], $example];
            }
        }

        $counts = $categories->top();
        $hints = [];
        if (($counts['unused dependencies'] ?? 0) > 0) {
            $hints[] = sprintf(
                '%d declared dependencies are not used by the code. Removing them is the cheapest upgrade step: '
                . 'every removed package is one less to upgrade.',
                $counts['unused dependencies'],
            );
        }

        if (($counts['shadow dependencies'] ?? 0) > 0) {
            $hints[] = sprintf(
                '%d packages are used but not declared (shadow dependencies). Declare them before upgrading, '
                . 'otherwise an unrelated update removes them.',
                $counts['shadow dependencies'],
            );
        }

        $metrics = [
            'issues' => $categories->total(),
        ];
        foreach ($counts as $category => $count) {
            $metrics[str_replace([' ', '-'], '_', $category)] = $count;
        }

        return new CheckResult(
            $this->name(),
            self::TITLE,
            CheckStatus::Ok,
            $categories->total() === 0
                ? 'Declared and used dependencies match.'
                : sprintf('%d dependency issues: %s.', $categories->total(), $this->describe($counts)),
            $metrics,
            [new Table('Dependency issues', ['Category', 'Package or symbol', 'Example usage'], array_slice($rows, 0, 60))],
            $hints,
        );
    }

    /**
     * @return list<SimpleXMLElement>
     */
    private function elements(SimpleXMLElement $parent, string $path): array
    {
        $found = $parent->xpath($path);

        return is_array($found) ? array_values($found) : [];
    }

    /**
     * @param array<string, int> $counts
     */
    private function describe(array $counts): string
    {
        $parts = [];
        foreach ($counts as $category => $count) {
            $parts[] = sprintf('%d %s', $count, $category);
        }

        return implode(', ', $parts);
    }
}
