<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Project;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Project\ProjectInspector;
use UpgradeScout\Support\ArrayReader;
use UpgradeScout\Tests\Support\TempDirectories;

#[CoversClass(ProjectInspector::class)]
#[UsesClass(ProjectInfo::class)]
#[UsesClass(ArrayReader::class)]
final class ProjectInspectorTest extends TestCase
{
    use TempDirectories;

    public function testInspectsTheFixtureProject(): void
    {
        $root = __DIR__ . '/../Fixtures/legacy-app';

        $project = new ProjectInspector()->inspect($root . '/');

        self::assertSame($root, $project->root);
        self::assertSame('acme/legacy-app', $project->name);
        self::assertSame('>=7.2', $project->phpConstraint);
        self::assertSame('7.2', $project->phpVersion);
        self::assertTrue($project->hasLock);
        self::assertSame(['psr/log', 'swiftmailer/swiftmailer', 'symfony/http-foundation', 'symfony/yaml'], $project->required);
        self::assertSame('6.3.0', $project->packageVersion('swiftmailer/swiftmailer'));
        self::assertSame(['swiftmailer/swiftmailer'], $project->abandoned);
        self::assertSame([$root . '/src'], $project->sourceDirs);
        self::assertSame([], $project->excludeDirs);
        self::assertSame([
            'Acme\\' => 'src',
        ], $project->namespaces);
    }

    public function testEmptyDirectoryFallsBackToDefaults(): void
    {
        $root = $this->tempProject([
            'vendor/.keep' => '',
            'var/.keep' => '',
            'src2/.keep' => '',
        ]);

        $project = new ProjectInspector()->inspect($root);

        self::assertSame(basename($root), $project->name);
        self::assertNull($project->phpConstraint);
        self::assertNull($project->phpVersion);
        self::assertFalse($project->hasLock);
        self::assertFalse($project->hasVendor);
        self::assertSame([], $project->packages);
        self::assertSame([], $project->required);
        self::assertSame([$root], $project->sourceDirs);
        self::assertSame([$root . '/vendor', $root . '/var'], $project->excludeDirs);
        self::assertSame([], $project->namespaces);
    }

    public function testLockedPackagesAndAbandonedFlags(): void
    {
        $root = $this->tempProject([
            'composer.json' => '{"name": "a/b"}',
            'composer.lock' => json_encode([
                'packages' => [
                    [
                        'name' => 'z/last',
                        'version' => 'v2.0.0',
                    ],
                    [
                        'name' => 'a/gone',
                        'version' => '1.0.0',
                        'abandoned' => true,
                    ],
                    [
                        'name' => 'm/moved',
                        'version' => '3.0.0',
                        'abandoned' => 'n/replacement',
                    ],
                    [
                        'name' => 'k/alive',
                        'version' => '4.0.0',
                        'abandoned' => false,
                    ],
                    [
                        'name' => 'e/empty',
                        'version' => '5.0.0',
                        'abandoned' => '',
                    ],
                ],
                'packages-dev' => [
                    [
                        'name' => 'd/dev',
                        'version' => 'v0.1.0',
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
            'vendor/composer/installed.json' => '{}',
        ]);

        $project = new ProjectInspector()->inspect($root);

        self::assertTrue($project->hasLock);
        self::assertTrue($project->hasVendor);
        self::assertSame('a/b', $project->name);
        self::assertSame(['a/gone', 'm/moved'], $project->abandoned);
        self::assertSame(
            [
                'a/gone' => '1.0.0',
                'd/dev' => '0.1.0',
                'e/empty' => '5.0.0',
                'k/alive' => '4.0.0',
                'm/moved' => '3.0.0',
                'z/last' => '2.0.0',
            ],
            $project->packages,
        );
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function constraints(): iterable
    {
        yield 'caret' => ['{"require": {"php": "^8.1"}}', '8.1'];
        yield 'range' => ['{"require": {"php": ">=7.2 <8.0"}}', '7.2'];
        yield 'or' => ['{"require": {"php": "~5.6 || ^7.0"}}', '5.6'];
        yield 'nothing matches' => ['{"require": {"php": "<5.0"}}', null];
        yield 'unparsable' => ['{"require": {"php": "garbage ^^"}}', null];
        yield 'platform wins' => ['{"require": {"php": "^8.1"}, "config": {"platform": {"php": "7.4.33"}}}', '7.4'];
        yield 'platform without constraint' => ['{"config": {"platform": {"php": "8.0.1"}}}', '8.0'];
        yield 'no php at all' => ['{"require": {"a/b": "*"}}', null];
    }

    #[DataProvider('constraints')]
    public function testPhpVersionIsDerivedFromPlatformOrConstraint(string $composerJson, ?string $expected): void
    {
        $root = $this->tempProject([
            'composer.json' => $composerJson,
        ]);

        self::assertSame($expected, new ProjectInspector()->inspect($root)->phpVersion);
    }

    public function testRequiredIgnoresPlatformPackages(): void
    {
        $root = $this->tempProject([
            'composer.json' => '{"require": {"php": ">=7.2", "ext-json": "*", "a/b": "^1.0"}}',
        ]);

        self::assertSame(['a/b'], new ProjectInspector()->inspect($root)->required);
        self::assertSame('>=7.2', new ProjectInspector()->inspect($root)->phpConstraint);
    }

    public function testSourceDirsFromAutoloadWithoutNestedOnesAndMissingOnes(): void
    {
        $root = $this->tempProject([
            'composer.json' => json_encode([
                'autoload' => [
                    'psr-4' => [
                        'App\\' => 'src/',
                        'App\\Sub\\' => ['src/Sub', 'extra'],
                        'Gone\\' => 'does-not-exist',
                    ],
                    'psr-0' => [
                        'Old_' => 'lib',
                    ],
                    'classmap' => ['classes'],
                ],
            ], JSON_THROW_ON_ERROR),
            'src/Sub/.keep' => '',
            'extra/.keep' => '',
            'lib/.keep' => '',
            'classes/.keep' => '',
        ]);

        $project = new ProjectInspector()->inspect($root);

        self::assertSame([$root . '/classes', $root . '/extra', $root . '/lib', $root . '/src'], $project->sourceDirs);
        self::assertSame([], $project->excludeDirs);
        self::assertSame([
            'App\\' => 'src',
            'App\\Sub\\' => 'src/Sub',
            'Gone\\' => 'does-not-exist',
        ], $project->namespaces);
    }

    public function testFallbackSourceDirsWithoutAutoload(): void
    {
        $root = $this->tempProject([
            'composer.json' => '{}',
            'app/.keep' => '',
            'lib/.keep' => '',
            'docs/.keep' => '',
        ]);

        $project = new ProjectInspector()->inspect($root);

        self::assertSame([$root . '/app', $root . '/lib'], $project->sourceDirs);
        self::assertSame([], $project->excludeDirs);
    }

    public function testAutoloadOfTheRootDirectoryAnalysesTheWholeProjectWithExcludes(): void
    {
        $root = $this->tempProject([
            'composer.json' => '{"autoload": {"psr-4": {"": ""}, "classmap": ["."]}}',
            'node_modules/.keep' => '',
            'sub/.keep' => '',
        ]);

        $project = new ProjectInspector()->inspect($root);

        self::assertSame([$root], $project->sourceDirs);
        self::assertSame([$root . '/node_modules'], $project->excludeDirs);
        self::assertSame([
            '' => '',
        ], $project->namespaces);
    }
}
