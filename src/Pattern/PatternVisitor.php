<?php

declare(strict_types=1);

namespace UpgradeScout\Pattern;

use PhpParser\Node;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\Exit_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Expr\ShellExec;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Echo_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\InlineHTML;
use PhpParser\NodeVisitorAbstract;

final class PatternVisitor extends NodeVisitorAbstract
{
    /**
     * @var array<string, int> pattern id => occurrences in the current file
     */
    private array $hits = [];

    public function __construct(
        private readonly PatternMatcher $matcher,
    ) {
    }

    /**
     * @return array<string, int>
     */
    public function takeHits(): array
    {
        $hits = $this->hits;
        $this->hits = [];

        return $hits;
    }

    public function enterNode(Node $node): null
    {
        foreach ($this->patternIds($node) as $id) {
            $this->hits[$id] = ($this->hits[$id] ?? 0) + 1;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function patternIds(Node $node): array
    {
        return match (true) {
            $node instanceof FuncCall && $node->name instanceof Name => $this->matcher->forFunction($node->name->getLast()),
            $node instanceof Variable && is_string($node->name) => $this->matcher->forSuperglobal($node->name),
            ($node instanceof New_ || $node instanceof StaticCall) && $node->class instanceof Name => $this->matcher->forClass($node->class->toString()),
            $node instanceof Global_ => $this->matcher->forConstruct(LanguageConstruct::GlobalStatement),
            $node instanceof Include_ => $this->matcher->forConstruct(LanguageConstruct::IncludeExpression),
            $node instanceof InlineHTML => $this->matcher->forConstruct(LanguageConstruct::InlineHtml),
            $node instanceof Echo_, $node instanceof Print_ => $this->matcher->forConstruct(LanguageConstruct::EchoOutput),
            $node instanceof Exit_ => $this->matcher->forConstruct(LanguageConstruct::ExitCall),
            $node instanceof ShellExec => $this->matcher->forConstruct(LanguageConstruct::Backticks),
            $node instanceof Eval_ => $this->matcher->forConstruct(LanguageConstruct::EvalCall),
            default => [],
        };
    }
}
