<?php

declare(strict_types=1);

namespace UpgradeScout\Process;

interface CommandRunner
{
    /**
     * @param list<string> $command
     */
    public function run(array $command, string $workingDirectory, int $timeoutSeconds): ProcessResult;
}
