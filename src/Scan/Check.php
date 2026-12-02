<?php

declare(strict_types=1);

namespace UpgradeScout\Scan;

interface Check
{
    public function name(): string;

    public function run(ScanContext $context): CheckResult;
}
