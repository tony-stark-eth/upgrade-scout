<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Pattern;

use PhpParser\NodeTraverser;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Pattern\LanguageConstruct;
use UpgradeScout\Pattern\Pattern;
use UpgradeScout\Pattern\PatternMatcher;
use UpgradeScout\Pattern\PatternVisitor;

#[CoversClass(PatternVisitor::class)]
#[UsesClass(PatternMatcher::class)]
#[UsesClass(Pattern::class)]
#[UsesClass(LanguageConstruct::class)]
final class PatternVisitorTest extends TestCase
{
    private const string CODE = <<<'PHP'
        <?php
        global $a;
        include 'x.php';
        ?>html<?php
        echo 1;
        print 2;
        exit;
        $s = `ls`;
        eval('1');
        foo();
        \App\Util\foo();
        $f();
        $_GET['a'];
        $$dynamic;
        new Bar();
        Baz::qux();
        new $className();
        $object->method();
        PHP;

    public function testEveryNodeKindIsCountedForItsPattern(): void
    {
        $visitor = $this->visit(self::CODE);

        self::assertSame(
            [
                'global' => 1,
                'include' => 1,
                'html' => 1,
                'echo' => 2,
                'exit' => 1,
                'shell' => 1,
                'eval' => 1,
                'func' => 2,
                'super' => 1,
                'class' => 2,
            ],
            $visitor->takeHits(),
        );
    }

    public function testTakeHitsResetsTheCounters(): void
    {
        $visitor = $this->visit('<?php foo();');

        self::assertSame([
            'func' => 1,
        ], $visitor->takeHits());
        self::assertSame([], $visitor->takeHits());
    }

    public function testNothingMatchesInPlainCode(): void
    {
        self::assertSame([], $this->visit('<?php $a = 1 + 2; strlen("x");')->takeHits());
    }

    private function visit(string $code): PatternVisitor
    {
        $visitor = new PatternVisitor(new PatternMatcher([
            new Pattern('global', 'g', 'c', 'r', constructs: [LanguageConstruct::GlobalStatement]),
            new Pattern('include', 'i', 'c', 'r', constructs: [LanguageConstruct::IncludeExpression]),
            new Pattern('html', 'h', 'c', 'r', constructs: [LanguageConstruct::InlineHtml]),
            new Pattern('echo', 'e', 'c', 'r', constructs: [LanguageConstruct::EchoOutput]),
            new Pattern('exit', 'x', 'c', 'r', constructs: [LanguageConstruct::ExitCall]),
            new Pattern('shell', 's', 'c', 'r', constructs: [LanguageConstruct::Backticks]),
            new Pattern('eval', 'v', 'c', 'r', constructs: [LanguageConstruct::EvalCall]),
            new Pattern('func', 'f', 'c', 'r', functions: ['foo']),
            new Pattern('super', 'u', 'c', 'r', superglobals: ['_GET']),
            new Pattern('class', 'k', 'c', 'r', classes: ['Bar', 'Baz']),
        ]));

        $statements = new ParserFactory()->createForNewestSupportedVersion()->parse($code) ?? [];
        new NodeTraverser($visitor)->traverse($statements);

        return $visitor;
    }
}
