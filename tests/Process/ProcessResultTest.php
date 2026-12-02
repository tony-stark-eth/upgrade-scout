<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Process;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Process\ProcessResult;

#[CoversClass(ProcessResult::class)]
final class ProcessResultTest extends TestCase
{
    public function testPayloadStartingAtTheFirstCharacter(): void
    {
        self::assertSame('{"a":1}', new ProcessResult(0, '{"a":1}', '')->payloadFrom('{'));
    }

    public function testPayloadAfterWarningLines(): void
    {
        $result = new ProcessResult(0, "Warning: something\nNotice: other\n  {\"a\":1}\n", '');

        self::assertSame('', $result->payloadFrom('{'), 'the payload must start at the beginning of a line');

        $result = new ProcessResult(0, "Warning: something\n{\"a\":1}\n", '');

        self::assertSame("{\"a\":1}\n", $result->payloadFrom('{'));
    }

    public function testPayloadIsEmptyWhenNothingMatches(): void
    {
        self::assertSame('', new ProcessResult(1, 'plain text', '')->payloadFrom('{'));
        self::assertSame('', new ProcessResult(1, '', '')->payloadFrom('<'));
    }

    public function testErrorExcerptPrefersStderr(): void
    {
        self::assertSame('bad', new ProcessResult(1, 'out', "  bad\n")->errorExcerpt());
    }

    public function testErrorExcerptFallsBackToStdout(): void
    {
        self::assertSame('out', new ProcessResult(1, " out \n", "  \n")->errorExcerpt());
    }

    public function testErrorExcerptIsTruncated(): void
    {
        $excerpt = new ProcessResult(1, '', str_repeat('x', 100))->errorExcerpt(20);

        self::assertSame(20, mb_strlen($excerpt));
        self::assertStringEndsWith(' ...', $excerpt);
    }

    public function testFailureReasonForATimeout(): void
    {
        self::assertSame('timed out', new ProcessResult(124, '', 'ignored', true)->failureReason());
    }

    public function testFailureReasonExplainsAPlatformMismatch(): void
    {
        $result = new ProcessResult(255, '', 'Fatal: Composer detected issues in your platform: Your Composer dependencies require PHP >= 9');

        self::assertStringContainsString('requires a newer PHP than the scanner runs (' . PHP_VERSION . ')', $result->failureReason());
        self::assertStringNotContainsString('Fatal', $result->failureReason());
    }

    public function testFailureReasonOtherwiseIsTheErrorExcerpt(): void
    {
        self::assertSame('plain failure', new ProcessResult(1, '', 'plain failure')->failureReason());
    }

    public function testDefaults(): void
    {
        $result = new ProcessResult(0, '', '');

        self::assertFalse($result->timedOut);
        self::assertSame('', $result->errorExcerpt());
    }
}
