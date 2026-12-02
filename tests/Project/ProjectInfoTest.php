<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Project;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Tests\Support\Factory;

#[CoversClass(ProjectInfo::class)]
final class ProjectInfoTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, ?int}>
     */
    public static function versions(): iterable
    {
        yield 'not declared' => [null, null];
        yield 'minor' => ['7.2', 70200];
        yield 'patch is ignored' => ['8.4.1', 80400];
        yield 'major only' => ['8', 80000];
    }

    #[DataProvider('versions')]
    public function testPhpVersionId(?string $version, ?int $expected): void
    {
        self::assertSame($expected, Factory::project(phpVersion: $version)->phpVersionId());
    }

    public function testPackageVersion(): void
    {
        $project = Factory::project(packages: [
            'psr/log' => '1.1.4',
        ]);

        self::assertSame('1.1.4', $project->packageVersion('psr/log'));
        self::assertNull($project->packageVersion('other/pkg'));
    }

    public function testRelativeStripsTheProjectRoot(): void
    {
        $project = Factory::project(root: '/project');

        self::assertSame('src/A.php', $project->relative('/project/src/A.php'));
        self::assertSame('/elsewhere/A.php', $project->relative('/elsewhere/A.php'));
        self::assertSame('/project', $project->relative('/project'));
        self::assertSame('/projectile/A.php', $project->relative('/projectile/A.php'));
    }
}
