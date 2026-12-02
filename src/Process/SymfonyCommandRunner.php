<?php

declare(strict_types=1);

namespace UpgradeScout\Process;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final readonly class SymfonyCommandRunner implements CommandRunner
{
    public function run(array $command, string $workingDirectory, int $timeoutSeconds): ProcessResult
    {
        $process = new Process($command, $workingDirectory, timeout: $timeoutSeconds);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            return new ProcessResult(124, $process->getOutput(), $process->getErrorOutput(), true);
        }

        return new ProcessResult($process->getExitCode() ?? 1, $process->getOutput(), $process->getErrorOutput());
    }
}
