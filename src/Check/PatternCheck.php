<?php

declare(strict_types=1);

namespace UpgradeScout\Check;

use UpgradeScout\Pattern\PatternScanner;
use UpgradeScout\Pattern\PatternUsage;
use UpgradeScout\Scan\Check;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\ScanContext;
use UpgradeScout\Scan\Table;

/**
 * Finds hand-rolled patterns that a Symfony component can replace step by step.
 */
final readonly class PatternCheck implements Check
{
    private const string TITLE = 'Replaceable patterns';

    public function __construct(
        private PatternScanner $scanner,
    ) {
    }

    public function name(): string
    {
        return 'patterns';
    }

    public function run(ScanContext $context): CheckResult
    {
        $scan = $this->scanner->scan($context->project);

        $rows = array_map(
            static function (PatternUsage $usage): array {
                $hotSpot = array_key_first($usage->files);

                return [
                    $usage->pattern->title,
                    sprintf('%s (%s)', $usage->pattern->component, $usage->pattern->replacement),
                    $usage->occurrences,
                    count($usage->files),
                    $hotSpot === null ? '' : sprintf('%s (%d)', $hotSpot, $usage->files[$hotSpot]),
                ];
            },
            $scan->usages,
        );

        $hints = [];
        foreach (array_slice($scan->usages, 0, 3) as $usage) {
            $hints[] = sprintf(
                'Strangler candidate "%s": %d occurrences in %d files. Wrap it behind %s in the new code zone '
                . 'and move callers over file by file.',
                $usage->pattern->title,
                $usage->occurrences,
                count($usage->files),
                $usage->pattern->component,
            );
        }

        return new CheckResult(
            $this->name(),
            self::TITLE,
            CheckStatus::Ok,
            sprintf(
                '%d replaceable patterns found in %d files (%d files could not be parsed).',
                count($scan->usages),
                $scan->scannedFiles,
                $scan->unparsableFiles,
            ),
            [
                'patterns_found' => count($scan->usages),
                'scanned_files' => $scan->scannedFiles,
                'unparsable_files' => $scan->unparsableFiles,
            ],
            [new Table('Candidates, most frequent first', ['Pattern', 'Replace with', 'Occurrences', 'Files', 'Hot spot'], $rows)],
            $hints,
        );
    }
}
