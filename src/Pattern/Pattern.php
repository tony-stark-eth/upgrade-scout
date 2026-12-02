<?php

declare(strict_types=1);

namespace UpgradeScout\Pattern;

/**
 * A fixed, hand-rolled way of doing something that a maintained component does better.
 * Names are matched case-insensitively; a trailing "*" matches a prefix.
 */
final readonly class Pattern
{
    /**
     * @param list<string>          $functions    e.g. "mysqli_*", "header"
     * @param list<string>          $superglobals without the dollar sign, e.g. "_GET"
     * @param list<string>          $classes      instantiated or statically called classes, e.g. "Swift_*"
     * @param list<LanguageConstruct> $constructs
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $component,
        public string $replacement,
        public array $functions = [],
        public array $superglobals = [],
        public array $classes = [],
        public array $constructs = [],
    ) {
    }
}
