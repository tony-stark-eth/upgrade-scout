<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Kit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use UpgradeScout\Kit\KitGenerator;
use UpgradeScout\Kit\KitOptions;
use UpgradeScout\Pattern\Pattern;
use UpgradeScout\Pattern\PatternScan;
use UpgradeScout\Pattern\PatternUsage;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Tests\Support\Factory;
use UpgradeScout\Tests\Support\TempDirectories;

#[CoversClass(KitGenerator::class)]
#[CoversClass(KitOptions::class)]
#[UsesClass(PatternScan::class)]
#[UsesClass(PatternUsage::class)]
#[UsesClass(Pattern::class)]
#[UsesClass(ProjectInfo::class)]
#[UsesClass(Factory::class)]
final class KitGeneratorTest extends TestCase
{
    use TempDirectories;

    public function testWritesTemplatesWithPlaceholdersReplaced(): void
    {
        $templates = $this->tempProject([
            'a.txt' => '{{project}}|{{namespace}}|{{namespace_json}}|{{legacy_dir}}|{{new_dir}}|{{legacy_level}}|{{php_version_id}}|{{target_php}}|{{max_files}}|{{min_model}}',
            'regex.txt' => '{{legacy_dir_regex}} {{new_dir_regex}}',
            '.hidden' => '{{project}}',
            'docs/deep/b.md' => 'keep {{unknown}}',
            'bin/check-mr-size' => '#!/bin/sh',
            'bin/check-baseline-shrinks' => '#!/bin/sh',
        ]);
        $out = $this->tempDir() . '/kit';

        $written = new KitGenerator($templates, new Filesystem())->generate(
            Factory::project(name: 'acme/legacy', phpVersion: '7.2'),
            new KitOptions('Acme\\Shop', 'src/app.v1', 'src/app2026', '5', 25, 'Claude Opus 5.5', '8.5'),
            new PatternScan(4, 0, []),
            $out,
        );

        self::assertSame(
            ['.hidden', 'a.txt', 'bin/check-baseline-shrinks', 'bin/check-mr-size', 'docs/deep/b.md', 'docs/strangler-candidates.md', 'regex.txt'],
            $written,
        );
        self::assertSame(
            'acme/legacy|Acme\Shop|Acme\\\\Shop|src/app.v1|src/app2026|5|70200|8.5|25|Claude Opus 5.5',
            file_get_contents($out . '/a.txt'),
        );
        self::assertSame('src/app\.v1 src/app2026', file_get_contents($out . '/regex.txt'));
        self::assertSame('acme/legacy', file_get_contents($out . '/.hidden'));
        self::assertSame('keep {{unknown}}', file_get_contents($out . '/docs/deep/b.md'));
        self::assertTrue(is_executable($out . '/bin/check-mr-size'));
        self::assertTrue(is_executable($out . '/bin/check-baseline-shrinks'));
        self::assertFalse(is_executable($out . '/a.txt'));
    }

    public function testRunningPhpVersionIsTheFallbackWhenTheProjectDeclaresNone(): void
    {
        $templates = $this->tempProject([
            'a.txt' => '{{php_version_id}}',
            'bin/check-mr-size' => '',
            'bin/check-baseline-shrinks' => '',
        ]);
        $out = $this->tempDir();

        new KitGenerator($templates, new Filesystem())->generate(
            Factory::project(phpVersion: null),
            new KitOptions('A', 'src', 'src2026', '0', 1, 'm', '8.5'),
            new PatternScan(0, 0, []),
            $out,
        );

        self::assertSame((string) PHP_VERSION_ID, file_get_contents($out . '/a.txt'));
    }

    public function testCandidatesListWithoutPatterns(): void
    {
        $out = $this->generate(new PatternScan(7, 0, []));

        $candidates = (string) file_get_contents($out . '/docs/strangler-candidates.md');

        self::assertStringStartsWith("# Strangler candidates for acme/app\n", $candidates);
        self::assertStringContainsString('found in 7 files', $candidates);
        self::assertStringContainsString('inside `src2026`', $candidates);
        self::assertStringContainsString('No known pattern was found.', $candidates);
    }

    public function testCandidatesListUsagesAndCapFilesAtFifteen(): void
    {
        $many = [];
        for ($i = 1; $i <= 17; ++$i) {
            $many[sprintf('src/F%02d.php', $i)] = 20 - $i;
        }

        $out = $this->generate(new PatternScan(30, 0, [
            new PatternUsage(new Pattern('mail', 'Hand-rolled mail', 'symfony/mailer', 'Mailer service'), 5, [
                'src/A.php' => 3,
                'src/B.php' => 2,
            ]),
            new PatternUsage(new Pattern('db', 'Raw database access', 'doctrine/dbal', 'connection'), 200, $many),
        ]));

        $candidates = (string) file_get_contents($out . '/docs/strangler-candidates.md');

        self::assertStringNotContainsString('No known pattern was found.', $candidates);
        self::assertStringContainsString("## Hand-rolled mail\n\n5 occurrences in 2 files. Replace with **symfony/mailer** (Mailer service).", $candidates);
        self::assertStringContainsString("| File | Occurrences |\n|---|---|\n| `src/A.php` | 3 |\n| `src/B.php` | 2 |", $candidates);
        self::assertStringContainsString('| `src/F15.php` | 5 |', $candidates);
        self::assertStringNotContainsString('src/F16.php', $candidates);
        self::assertStringContainsString('| ... and 2 more files | |', $candidates);
        self::assertSame(1, substr_count($candidates, 'more files'), 'a short list has no "more files" row');
    }

    public function testShippedTemplatesLeaveNoOfOurPlaceholdersBehind(): void
    {
        $out = $this->tempDir();

        $written = new KitGenerator(dirname(__DIR__, 2) . '/resources/kit', new Filesystem())->generate(
            Factory::project(name: 'acme/legacy'),
            new KitOptions('Acme', 'src', 'src2026', '5', 50, 'Claude Opus 5.5', '8.5'),
            new PatternScan(0, 0, []),
            $out,
        );

        self::assertContains('KIT.md', $written);
        self::assertContains('docs/strangler-candidates.md', $written);
        foreach ($written as $file) {
            self::assertFileExists($out . '/' . $file);
            self::assertDoesNotMatchRegularExpression(
                '/\{\{(project|namespace|namespace_json|legacy_dir|new_dir|legacy_dir_regex|new_dir_regex|legacy_level|php_version_id|target_php|max_files|min_model)\}\}/',
                (string) file_get_contents($out . '/' . $file),
                $file,
            );
        }
    }

    private function generate(PatternScan $scan): string
    {
        $templates = $this->tempProject([
            'bin/check-mr-size' => '',
            'bin/check-baseline-shrinks' => '',
        ]);
        $out = $this->tempDir();

        new KitGenerator($templates, new Filesystem())->generate(
            Factory::project(),
            new KitOptions('A', 'src', 'src2026', '0', 1, 'm', '8.5'),
            $scan,
            $out,
        );

        return $out;
    }
}
