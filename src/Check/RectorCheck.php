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
 * Dry run only: shows how much of the upgrade Rector can do mechanically. Nothing is written.
 */
final readonly class RectorCheck implements Check
{
    private const string TITLE = 'Rector (dry run)';

    public function __construct(
        private CommandRunner $runner,
    ) {
    }

    public function name(): string
    {
        return 'rector';
    }

    public function run(ScanContext $context): CheckResult
    {
        $config = $context->writeWorkFile('rector.php', $this->config($context));

        $result = $this->runner->run(
            [$context->bin(Tool::Rector), 'process', '--dry-run', '--config=' . $config, '--output-format=json'],
            $context->workDir,
            $context->timeoutSeconds,
        );
        $payload = $result->payloadFrom('{');
        $context->saveRaw('rector.json', $payload);

        $report = ArrayReader::fromJson($payload);
        if (! $report->has('totals')) {
            $fatal = implode(' ', $report->strings('fatal_errors'));

            return CheckResult::failed(
                $this->name(),
                self::TITLE,
                'Rector produced no result: ' . ($fatal !== '' ? $fatal : $result->failureReason()),
            );
        }

        $rules = new Counter();
        $files = new Counter();
        foreach ($report->children('file_diffs') as $diff) {
            foreach ($diff->strings('applied_rectors') as $rule) {
                $rules->add($this->shortName($rule));
                $files->add($diff->string('file'));
            }
        }

        $changedFiles = $report->child('totals')->int('changed_files');
        $errors = $report->child('totals')->int('errors');

        $hints = [];
        if ($changedFiles > 0) {
            $hints[] = sprintf(
                'Rector can rewrite %d files towards PHP %s mechanically (%d rule applications, %d distinct rules). '
                . 'Apply them rule by rule in small merge requests, never in one sweep.',
                $changedFiles,
                $context->targetPhp,
                $rules->total(),
                $rules->distinct(),
            );
        }

        $ruleRows = [];
        foreach ($rules->top(20) as $rule => $count) {
            $ruleRows[] = [$rule, $count];
        }

        $fileRows = [];
        foreach ($files->top(10) as $file => $count) {
            $fileRows[] = [$file, $count];
        }

        return new CheckResult(
            $this->name(),
            self::TITLE,
            CheckStatus::Ok,
            sprintf(
                '%d files would change towards PHP %s through %d rule applications. %d files could not be processed.',
                $changedFiles,
                $context->targetPhp,
                $rules->total(),
                $errors,
            ),
            [
                'changed_files' => $changedFiles,
                'rule_applications' => $rules->total(),
                'distinct_rules' => $rules->distinct(),
                'unprocessable_files' => $errors,
            ],
            [
                new Table('Rules that would apply', ['Rule', 'Files'], $ruleRows),
                new Table('Files with most rule applications', ['File', 'Rules'], $fileRows),
            ],
            $hints,
        );
    }

    private function config(ScanContext $context): string
    {
        $project = $context->project;
        $paths = var_export($project->sourceDirs, true);
        $skip = var_export($project->excludeDirs, true);
        $root = var_export($project->root, true);
        $cache = var_export($context->workDir . '/rector-cache', true);
        $autoload = var_export(is_dir($project->root . '/vendor') ? [$project->root . '/vendor'] : [], true);

        // Rector resolves the installed package versions from the working directory. The framework
        // rule sets therefore need the project as working directory, but only after Rector has
        // booted: started inside the project, Rector would execute the project's autoloader.
        $composerBased = $project->hasVendor
            ? "\n    ->withComposerBased(twig: true, doctrine: true, phpunit: true, symfony: true)"
            : '';

        return <<<PHP
            <?php

            declare(strict_types=1);

            use Rector\Config\RectorConfig;

            chdir({$root});

            return RectorConfig::configure()
                ->withPaths({$paths})
                ->withSkip({$skip})
                ->withPhpVersion({$context->targetPhpId()})
                ->withPhpSets(){$composerBased}
                ->withAutoloadPaths({$autoload})
                ->withCache({$cache});

            PHP;
    }

    private function shortName(string $class): string
    {
        $position = strrpos($class, '\\');

        return $position === false ? $class : substr($class, $position + 1);
    }
}
