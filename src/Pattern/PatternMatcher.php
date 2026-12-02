<?php

declare(strict_types=1);

namespace UpgradeScout\Pattern;

final class PatternMatcher
{
    /**
     * @var array<string, array<string, list<string>>> kind => exact lower-case name => pattern ids
     */
    private array $exact = [];

    /**
     * @var array<string, list<array{string, string}>> kind => [prefix, pattern id]
     */
    private array $prefixes = [];

    /**
     * @param list<Pattern> $patterns
     */
    public function __construct(array $patterns)
    {
        foreach ($patterns as $pattern) {
            $this->register('function', $pattern->functions, $pattern->id);
            $this->register('class', $pattern->classes, $pattern->id);
            $this->register('superglobal', $pattern->superglobals, $pattern->id);
            $this->register(
                'construct',
                array_map(static fn (LanguageConstruct $construct): string => $construct->value, $pattern->constructs),
                $pattern->id,
            );
        }
    }

    /**
     * @return list<string> ids of the patterns this function call belongs to
     */
    public function forFunction(string $name): array
    {
        return $this->match('function', $name);
    }

    /**
     * @return list<string>
     */
    public function forClass(string $name): array
    {
        return $this->match('class', ltrim($name, '\\'));
    }

    /**
     * @return list<string>
     */
    public function forSuperglobal(string $name): array
    {
        return $this->match('superglobal', $name);
    }

    /**
     * @return list<string>
     */
    public function forConstruct(LanguageConstruct $construct): array
    {
        return $this->match('construct', $construct->value);
    }

    /**
     * @param list<string> $names
     */
    private function register(string $kind, array $names, string $id): void
    {
        foreach ($names as $name) {
            $name = strtolower($name);
            if (str_ends_with($name, '*')) {
                $this->prefixes[$kind][] = [substr($name, 0, -1), $id];
            } else {
                $this->exact[$kind][$name][] = $id;
            }
        }
    }

    /**
     * @return list<string>
     */
    private function match(string $kind, string $name): array
    {
        $name = strtolower($name);
        $ids = $this->exact[$kind][$name] ?? [];
        foreach ($this->prefixes[$kind] ?? [] as [$prefix, $id]) {
            if (str_starts_with($name, $prefix)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
