<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Pattern;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Pattern\LanguageConstruct;
use UpgradeScout\Pattern\Pattern;
use UpgradeScout\Pattern\PatternMatcher;

#[CoversClass(PatternMatcher::class)]
#[UsesClass(Pattern::class)]
#[UsesClass(LanguageConstruct::class)]
final class PatternMatcherTest extends TestCase
{
    private PatternMatcher $matcher;

    protected function setUp(): void
    {
        $this->matcher = new PatternMatcher([
            new Pattern(
                'http',
                'Http',
                'c',
                'r',
                functions: ['Header', 'session_*'],
                superglobals: ['_GET'],
                classes: ['Swift_*', 'Exact\\Mailer'],
                constructs: [LanguageConstruct::EchoOutput],
            ),
            new Pattern('session', 'Session', 'c', 'r', functions: ['session_start', 'header'], superglobals: ['_SESSION']),
            new Pattern('empty', 'Empty', 'c', 'r'),
        ]);
    }

    public function testFunctionsMatchCaseInsensitivelyAndExactly(): void
    {
        self::assertSame(['http', 'session'], $this->matcher->forFunction('HEADER'));
        self::assertSame([], $this->matcher->forFunction('headers'));
    }

    public function testFunctionPrefixesMatch(): void
    {
        self::assertSame(['http'], $this->matcher->forFunction('session_destroy'));
    }

    public function testExactAndPrefixMatchesAreCombined(): void
    {
        self::assertSame(['session', 'http'], $this->matcher->forFunction('session_start'));
    }

    public function testUnknownFunctionMatchesNothing(): void
    {
        self::assertSame([], $this->matcher->forFunction('strlen'));
    }

    public function testClassesIgnoreTheLeadingBackslash(): void
    {
        self::assertSame(['http'], $this->matcher->forClass('\\exact\\mailer'));
        self::assertSame(['http'], $this->matcher->forClass('Swift_Message'));
        self::assertSame([], $this->matcher->forClass('Other'));
    }

    public function testSuperglobals(): void
    {
        self::assertSame(['http'], $this->matcher->forSuperglobal('_GET'));
        self::assertSame(['session'], $this->matcher->forSuperglobal('_SESSION'));
        self::assertSame([], $this->matcher->forSuperglobal('_POST'));
    }

    public function testConstructs(): void
    {
        self::assertSame(['http'], $this->matcher->forConstruct(LanguageConstruct::EchoOutput));
        self::assertSame([], $this->matcher->forConstruct(LanguageConstruct::EvalCall));
    }
}
