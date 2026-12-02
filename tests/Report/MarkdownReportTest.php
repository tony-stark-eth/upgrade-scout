<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Report;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Report\MarkdownReport;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\ScanResult;
use UpgradeScout\Scan\Table;
use UpgradeScout\Tests\Support\Factory;

#[CoversClass(MarkdownReport::class)]
#[UsesClass(ScanResult::class)]
#[UsesClass(CheckResult::class)]
#[UsesClass(CheckStatus::class)]
#[UsesClass(Table::class)]
#[UsesClass(ProjectInfo::class)]
#[UsesClass(Factory::class)]
final class MarkdownReportTest extends TestCase
{
    public function testRendersSummaryHintsAndSections(): void
    {
        $result = new ScanResult(
            Factory::project(name: 'acme/legacy', phpConstraint: '>=7.2', phpVersion: '7.2'),
            '8.5',
            '2026-12-02',
            [
                new CheckResult(
                    'a',
                    'First | check',
                    CheckStatus::Ok,
                    "multi\nline | summary",
                    tables: [
                        new Table('Filled', ['Name', 'Count|x'], [['a|b', 1], ['c', 2.5]]),
                        new Table('Empty', ['Name'], []),
                    ],
                    hints: ['Do this first.', 'Then that.'],
                    seconds: 1.5,
                ),
                new CheckResult('b', 'Second', CheckStatus::Failed, 'It broke.', seconds: 0.2),
            ],
        );

        $markdown = new MarkdownReport()->render($result);

        self::assertStringStartsWith("# Upgrade report: acme/legacy\n", $markdown);
        self::assertStringContainsString(
            'Scanned on 2026-12-02. PHP constraint `>=7.2`, analysed as PHP 7.2, upgrade target PHP 8.5.',
            $markdown,
        );
        self::assertStringContainsString("| Check | Status | Result |\n|---|---|---|\n", $markdown);
        self::assertStringContainsString('| First \| check | ok | multi line \| summary |', $markdown);
        self::assertStringContainsString('| Second | failed | It broke. |', $markdown);
        self::assertStringContainsString("## Suggested first steps\n\n1. Do this first.\n2. Then that.\n", $markdown);
        self::assertStringContainsString("## First | check\n\nmulti\nline | summary\n", $markdown);
        self::assertStringContainsString("### Filled\n\n| Name | Count\|x |\n|---|---|\n| a\|b | 1 |\n| c | 2.5 |", $markdown);
        self::assertStringNotContainsString('### Empty', $markdown);
        self::assertStringContainsString('Status: **failed**.', $markdown);
        self::assertSame(1, substr_count($markdown, 'Status: **'), 'ok checks show no status line');
        self::assertStringContainsString('_Took 1.5 s._', $markdown);
        self::assertStringEndsWith("_Took 0.2 s._\n", $markdown);
    }

    public function testUndeclaredPhpAndNoHints(): void
    {
        $result = new ScanResult(
            Factory::project(phpConstraint: null, phpVersion: null),
            '8.4',
            '2026-12-02',
            [new CheckResult('a', 'A', CheckStatus::Skipped, 'Not run.')],
        );

        $markdown = new MarkdownReport()->render($result);

        self::assertStringContainsString('PHP constraint `not declared`, analysed as PHP unknown', $markdown);
        self::assertStringNotContainsString('Suggested first steps', $markdown);
        self::assertStringContainsString('Status: **skipped**.', $markdown);
    }
}
