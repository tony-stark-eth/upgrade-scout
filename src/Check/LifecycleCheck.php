<?php

declare(strict_types=1);

namespace UpgradeScout\Check;

use DateTimeImmutable;
use UpgradeScout\Scan\Check;
use UpgradeScout\Scan\CheckResult;
use UpgradeScout\Scan\CheckStatus;
use UpgradeScout\Scan\ScanContext;
use UpgradeScout\Scan\Table;
use UpgradeScout\Support\ArrayReader;

final readonly class LifecycleCheck implements Check
{
    private const string TITLE = 'Lifecycle and end-of-life';

    /**
     * Product in the lifecycle data => packages whose locked version tells the product version.
     */
    private const array FRAMEWORK_PACKAGES = [
        'symfony' => ['symfony/framework-bundle', 'symfony/http-kernel', 'symfony/http-foundation', 'symfony/console'],
        'laravel' => ['laravel/framework'],
    ];

    public function __construct(
        private string $lifecycleFile,
    ) {
    }

    public function name(): string
    {
        return 'lifecycle';
    }

    public function run(ScanContext $context): CheckResult
    {
        $content = is_file($this->lifecycleFile) ? file_get_contents($this->lifecycleFile) : false;
        $data = ArrayReader::fromJson($content === false ? '' : $content);
        if ($data->isEmpty()) {
            return CheckResult::failed($this->name(), self::TITLE, 'Lifecycle data file is missing or unreadable.');
        }

        $project = $context->project;
        $products = $data->child('products');

        $versions = [];
        if ($project->phpVersion !== null) {
            $versions['php'] = ['PHP', $project->phpVersion];
        }

        foreach (self::FRAMEWORK_PACKAGES as $product => $packages) {
            foreach ($packages as $package) {
                $version = $project->packageVersion($package);
                if ($version !== null) {
                    $versions[$product] = [sprintf('%s (%s)', ucfirst($product), $package), $version];

                    break;
                }
            }
        }

        $rows = [];
        $hints = [];
        $expired = 0;
        foreach ($versions as $product => [$label, $version]) {
            $cycle = $this->findCycle($products->children($product), $version);
            if (! $cycle instanceof ArrayReader) {
                $rows[] = [$label, $version, 'unknown', 'not in lifecycle data'];

                continue;
            }

            $eol = DateTimeImmutable::createFromFormat('!Y-m-d', $cycle->string('eol'));
            if ($eol === false) {
                $rows[] = [$label, $version, $cycle->string('eol'), 'no end-of-life date published'];

                continue;
            }

            if ($eol < $context->today) {
                ++$expired;
                $rows[] = [$label, $version, $eol->format('Y-m-d'), 'END OF LIFE, no security fixes'];
                $hints[] = sprintf(
                    '%s %s has been end-of-life since %s: it receives no security fixes.',
                    $label,
                    $cycle->string('cycle'),
                    $eol->format('Y-m-d'),
                );

                continue;
            }

            $days = $context->today->diff($eol)->days;
            $rows[] = [$label, $version, $eol->format('Y-m-d'), sprintf('supported, %d days left', $days)];
        }

        if ($project->abandoned !== []) {
            $hints[] = sprintf(
                'Abandoned by their maintainers and in need of a replacement (%d): %s.',
                count($project->abandoned),
                implode(', ', $project->abandoned),
            );
        }

        $tables = [new Table('Runtime and framework', ['Product', 'Version', 'Security support until', 'Status'], $rows)];
        if ($project->abandoned !== []) {
            $tables[] = new Table(
                'Abandoned packages',
                ['Package', 'Version'],
                array_map(
                    static fn (string $name): array => [$name, $project->packageVersion($name) ?? ''],
                    $project->abandoned,
                ),
            );
        }

        return new CheckResult(
            $this->name(),
            self::TITLE,
            CheckStatus::Ok,
            sprintf(
                'End-of-life runtime or framework versions: %d of %d. Abandoned packages: %d.',
                $expired,
                count($versions),
                count($project->abandoned),
            ),
            [
                'end_of_life' => $expired,
                'abandoned_packages' => count($project->abandoned),
                'lifecycle_data_from' => $data->string('generated'),
            ],
            $tables,
            $hints,
        );
    }

    /**
     * @param list<ArrayReader> $cycles
     */
    private function findCycle(array $cycles, string $version): ?ArrayReader
    {
        $parts = explode('.', $version);
        $minor = $parts[0] . '.' . ($parts[1] ?? '0');

        foreach ([$minor, $parts[0]] as $wanted) {
            foreach ($cycles as $cycle) {
                if ($cycle->string('cycle') === $wanted) {
                    return $cycle;
                }
            }
        }

        return null;
    }
}
