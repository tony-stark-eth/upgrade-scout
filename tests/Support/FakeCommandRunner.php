<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Support;

use LogicException;
use UpgradeScout\Process\CommandRunner;
use UpgradeScout\Process\ProcessResult;

/**
 * Returns the queued results in order and records every call.
 */
final class FakeCommandRunner implements CommandRunner
{
    /**
     * @var list<array{command: list<string>, workingDirectory: string, timeoutSeconds: int}>
     */
    private array $calls = [];

    /**
     * @param list<ProcessResult> $results
     */
    public function __construct(
        private array $results = [],
    ) {
    }

    public function run(array $command, string $workingDirectory, int $timeoutSeconds): ProcessResult
    {
        $this->calls[] = [
            'command' => $command,
            'workingDirectory' => $workingDirectory,
            'timeoutSeconds' => $timeoutSeconds,
        ];

        $result = array_shift($this->results);
        if ($result === null) {
            throw new LogicException('FakeCommandRunner has no queued result left.');
        }

        return $result;
    }

    /**
     * @return list<array{command: list<string>, workingDirectory: string, timeoutSeconds: int}>
     */
    public function calls(): array
    {
        return $this->calls;
    }

    public static function ok(string $stdout): ProcessResult
    {
        return new ProcessResult(0, $stdout, '');
    }
}
