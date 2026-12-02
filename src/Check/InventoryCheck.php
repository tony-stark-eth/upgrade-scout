<?php

declare(strict_types=1);

namespace UpgradeScout\Check;

use SplFileInfo;
use Symfony\Component\Finder\Finder;
use UpgradeScout\Scan\Check;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\ScanContext;
use UpgradeScout\Scan\Table;

final readonly class InventoryCheck implements Check
{
    private const string TITLE = 'Inventory';

    private const string END_TO_END = 'End-to-end tests';

    private const array END_TO_END_PACKAGES = [
        'symfony/panther', 'behat/behat', 'codeception/codeception', 'laravel/dusk', 'facebook/webdriver', 'php-webdriver/webdriver',
    ];

    private const array TOOLING = [
        'PHPStan' => ['phpstan.neon', 'phpstan.neon.dist', 'phpstan.dist.neon'],
        'PHPStan baseline' => ['phpstan-baseline.neon', 'phpstan-baseline.php'],
        'Rector' => ['rector.php'],
        'Psalm' => ['psalm.xml', 'psalm.xml.dist'],
        'Coding standard' => ['ecs.php', '.php-cs-fixer.php', '.php-cs-fixer.dist.php', 'phpcs.xml', 'phpcs.xml.dist'],
        'PHPUnit' => ['phpunit.xml', 'phpunit.xml.dist', 'phpunit.dist.xml'],
        'Mutation testing' => ['infection.json', 'infection.json5', 'infection.json.dist'],
        self::END_TO_END => [
            'playwright.config.ts', 'playwright.config.js', 'cypress.config.ts', 'cypress.config.js',
            'cypress.json', 'behat.yml', 'behat.yml.dist', 'codeception.yml',
        ],
        'CI' => ['.gitlab-ci.yml', '.github/workflows', 'Jenkinsfile', 'bitbucket-pipelines.yml', '.circleci'],
        'Docker' => ['Dockerfile', 'docker-compose.yml', 'docker-compose.yaml', 'compose.yml', 'compose.yaml'],
        'AI agent rules' => ['AGENTS.md', 'CLAUDE.md', '.cursorrules'],
    ];

    public function name(): string
    {
        return 'inventory';
    }

    public function run(ScanContext $context): CheckResult
    {
        $project = $context->project;

        $rows = [];
        $files = 0;
        $lines = 0;
        foreach ($project->sourceDirs as $dir) {
            [$dirFiles, $dirLines] = $this->measure($dir, $project->excludeDirs);
            $rows[] = [$project->relative($dir) === $dir ? '.' : $project->relative($dir), $dirFiles, $dirLines];
            $files += $dirFiles;
            $lines += $dirLines;
        }

        $tooling = [];
        $missing = [];
        foreach (self::TOOLING as $label => $candidates) {
            $found = array_values(array_filter(
                $candidates,
                static fn (string $candidate): bool => file_exists($project->root . '/' . $candidate),
            ));
            if ($label === self::END_TO_END) {
                array_push($found, ...array_values(array_filter(
                    self::END_TO_END_PACKAGES,
                    static fn (string $package): bool => $project->packageVersion($package) !== null,
                )));
            }

            $tooling[] = [$label, $found === [] ? 'missing' : implode(', ', $found)];
            if ($found === []) {
                $missing[] = $label;
            }
        }

        $testFiles = $this->countTestFiles($project->root);

        $hints = [];
        if (! $project->hasVendor) {
            $hints[] = 'Install the dependencies (`composer install --no-scripts --no-plugins`) and scan again: '
                . 'without `vendor/` the analysers cannot resolve library classes and report too much.';
        }

        if (in_array(self::END_TO_END, $missing, true)) {
            $hints[] = 'No end-to-end test setup found. For legacy code they are the quality gate that matters: '
                . 'record the critical user journeys as scenarios before the first refactoring.';
        }

        return new CheckResult(
            $this->name(),
            self::TITLE,
            CheckStatus::Ok,
            sprintf(
                '%d PHP files with %d lines, %d locked packages, %d test files.',
                $files,
                $lines,
                count($project->packages),
                $testFiles,
            ),
            [
                'php_constraint' => $project->phpConstraint ?? 'not declared',
                'php_analysed_as' => $project->phpVersion ?? 'unknown',
                'php_files' => $files,
                'php_lines' => $lines,
                'locked_packages' => count($project->packages),
                'direct_requirements' => count($project->required),
                'test_files' => $testFiles,
                'vendor_installed' => $project->hasVendor ? 'yes' : 'no',
            ],
            [
                new Table('Source directories', ['Directory', 'PHP files', 'Lines'], $rows),
                new Table('Tooling already in the project', ['Area', 'Found'], $tooling),
            ],
            $hints,
        );
    }

    /**
     * @param list<string> $excludeDirs
     *
     * @return array{int, int}
     */
    private function measure(string $dir, array $excludeDirs): array
    {
        $finder = Finder::create()
            ->files()
            ->in($dir)
            ->name(['*.php', '*.inc', '*.phtml'])
            ->filter(static fn (SplFileInfo $file): bool => array_all($excludeDirs, fn (string $excluded): bool => ! str_starts_with($file->getPathname(), $excluded . '/')));

        $files = 0;
        $lines = 0;
        foreach ($finder as $file) {
            ++$files;
            $lines += substr_count($file->getContents(), "\n") + 1;
        }

        return [$files, $lines];
    }

    private function countTestFiles(string $root): int
    {
        $dirs = array_values(array_filter(
            [$root . '/tests', $root . '/test', $root . '/Tests'],
            is_dir(...),
        ));

        return $dirs === [] ? 0 : Finder::create()->files()->in($dirs)->name(['*Test.php', '*Cest.php', '*.feature'])->count();
    }
}
