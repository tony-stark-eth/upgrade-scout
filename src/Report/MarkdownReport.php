<?php

declare(strict_types=1);

namespace UpgradeScout\Report;

use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\ScanResult;
use UpgradeScout\Scan\Table;

final readonly class MarkdownReport
{
    public function render(ScanResult $result): string
    {
        $project = $result->project;
        $lines = [
            sprintf('# Upgrade report: %s', $project->name),
            '',
            sprintf(
                'Scanned on %s. PHP constraint `%s`, analysed as PHP %s, upgrade target PHP %s.',
                $result->date,
                $project->phpConstraint ?? 'not declared',
                $project->phpVersion ?? 'unknown',
                $result->targetPhp,
            ),
            '',
            '## Summary',
            '',
            '| Check | Status | Result |',
            '|---|---|---|',
        ];

        foreach ($result->checks as $check) {
            $lines[] = sprintf(
                '| %s | %s | %s |',
                self::cell($check->title),
                $check->status->value,
                self::cell($check->summary),
            );
        }

        $hints = $result->hints();
        if ($hints !== []) {
            $lines[] = '';
            $lines[] = '## Suggested first steps';
            $lines[] = '';
            foreach ($hints as $index => $hint) {
                $lines[] = sprintf('%d. %s', $index + 1, $hint);
            }
        }

        foreach ($result->checks as $check) {
            array_push($lines, ...$this->section($check));
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @return list<string>
     */
    private function section(CheckResult $check): array
    {
        $lines = ['', sprintf('## %s', $check->title), '', $check->summary];
        if ($check->status !== CheckStatus::Ok) {
            $lines[] = '';
            $lines[] = sprintf('Status: **%s**.', $check->status->value);
        }

        foreach ($check->tables as $table) {
            if ($table->rows !== []) {
                array_push($lines, ...$this->table($table));
            }
        }

        $lines[] = '';
        $lines[] = sprintf('_Took %.1f s._', $check->seconds);

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function table(Table $table): array
    {
        $lines = [
            '',
            sprintf('### %s', $table->title),
            '',
            '| ' . implode(' | ', array_map(self::cell(...), $table->headers)) . ' |',
            '|' . str_repeat('---|', count($table->headers)),
        ];

        foreach ($table->rows as $row) {
            $lines[] = '| ' . implode(' | ', array_map(
                static fn (string|int|float $value): string => self::cell((string) $value),
                $row,
            )) . ' |';
        }

        return $lines;
    }

    private static function cell(string $value): string
    {
        return str_replace(['|', "\n", "\r"], ['\|', ' ', ''], $value);
    }
}
