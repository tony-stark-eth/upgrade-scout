<?php

declare(strict_types=1);

namespace UpgradeScout\Scan;

use Throwable;

final readonly class Scanner
{
    /**
     * @param list<Check> $checks
     */
    public function __construct(
        private array $checks,
    ) {
    }

    /**
     * @return list<string>
     */
    public function checkNames(): array
    {
        return array_map(static fn (Check $check): string => $check->name(), $this->checks);
    }

    /**
     * A legacy project breaks tools in ways nobody predicts. One failing check must never
     * cost the results of the others, so every failure becomes a "failed" entry in the report.
     *
     * @param list<string>               $only     empty means all checks
     * @param callable(string): void     $onStart
     * @param callable(CheckResult): void $onFinish
     */
    public function scan(ScanContext $context, array $only, callable $onStart, callable $onFinish): ScanResult
    {
        $results = [];
        foreach ($this->checks as $check) {
            if ($only !== [] && ! in_array($check->name(), $only, true)) {
                continue;
            }

            $onStart($check->name());
            $started = microtime(true);

            try {
                $result = $check->run($context);
            } catch (Throwable $throwable) {
                $result = CheckResult::failed(
                    $check->name(),
                    $check->name(),
                    sprintf('Check crashed: %s', $throwable->getMessage()),
                );
            }

            $result = $result->withSeconds(microtime(true) - $started);
            $onFinish($result);
            $results[] = $result;
        }

        return new ScanResult(
            $context->project,
            $context->targetPhp,
            $context->today->format('Y-m-d'),
            $results,
        );
    }
}
