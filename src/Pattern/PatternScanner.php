<?php

declare(strict_types=1);

namespace UpgradeScout\Pattern;

use PhpParser\Error;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\Finder;
use UpgradeScout\Project\ProjectInfo;
use UpgradeScout\Support\Counter;

final readonly class PatternScanner
{
    /**
     * @param list<Pattern> $patterns
     */
    public function __construct(
        private array $patterns,
    ) {
    }

    public function scan(ProjectInfo $project): PatternScan
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $visitor = new PatternVisitor(new PatternMatcher($this->patterns));
        $traverser = new NodeTraverser(new NameResolver(), $visitor);

        /** @var array<string, Counter> $perPattern */
        $perPattern = [];
        $scanned = 0;
        $unparsable = 0;

        foreach ($this->files($project) as $path) {
            ++$scanned;
            $content = (string) file_get_contents($path);

            try {
                $traverser->traverse($parser->parse($content) ?? []);
            } catch (Error) {
                ++$unparsable;
                $visitor->takeHits();

                continue;
            }

            foreach ($visitor->takeHits() as $id => $count) {
                $perPattern[$id] ??= new Counter();
                $perPattern[$id]->add($project->relative($path), $count);
            }
        }

        $usages = [];
        foreach ($this->patterns as $pattern) {
            $counter = $perPattern[$pattern->id] ?? null;
            if ($counter !== null) {
                $usages[] = new PatternUsage($pattern, $counter->total(), $counter->top());
            }
        }

        usort(
            $usages,
            static fn (PatternUsage $a, PatternUsage $b): int => [$b->occurrences, $a->pattern->id] <=> [$a->occurrences, $b->pattern->id],
        );

        return new PatternScan($scanned, $unparsable, $usages);
    }

    /**
     * @return list<string> absolute paths
     */
    private function files(ProjectInfo $project): array
    {
        $finder = Finder::create()->files()->in($project->sourceDirs)->name(['*.php', '*.inc', '*.phtml'])->sortByName();

        $paths = [];
        foreach ($finder as $file) {
            foreach ($project->excludeDirs as $excluded) {
                if (str_starts_with($file->getPathname(), $excluded . '/')) {
                    continue 2;
                }
            }

            $paths[] = $file->getPathname();
        }

        return $paths;
    }
}
