<?php

declare(strict_types=1);

namespace UpgradeScout\Kit;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use UpgradeScout\Pattern\PatternScan;
use UpgradeScout\Project\ProjectInfo;

/**
 * Writes the two-zone starter kit: templates from resources/kit with the project's
 * values filled in, plus the list of strangler candidates found in the project.
 */
final readonly class KitGenerator
{
    private const array EXECUTABLES = ['bin/check-mr-size', 'bin/check-baseline-shrinks'];

    public function __construct(
        private string $templateDir,
        private Filesystem $filesystem,
    ) {
    }

    /**
     * @return list<string> relative paths of the written files
     */
    public function generate(ProjectInfo $project, KitOptions $options, PatternScan $scan, string $outputDir): array
    {
        $replacements = [
            '{{project}}' => $project->name,
            '{{namespace}}' => $options->namespace,
            '{{namespace_json}}' => str_replace('\\', '\\\\', $options->namespace),
            '{{legacy_dir}}' => $options->legacyDir,
            '{{new_dir}}' => $options->newDir,
            '{{legacy_dir_regex}}' => preg_quote($options->legacyDir, '#'),
            '{{new_dir_regex}}' => preg_quote($options->newDir, '#'),
            '{{legacy_level}}' => $options->legacyLevel,
            '{{php_version_id}}' => (string) ($project->phpVersionId() ?? PHP_VERSION_ID),
            '{{target_php}}' => $options->targetPhp,
            '{{max_files}}' => (string) $options->maxChangedFiles,
            '{{min_model}}' => $options->minModel,
        ];

        $written = [];
        foreach (Finder::create()->files()->in($this->templateDir)->ignoreDotFiles(false)->sortByName() as $template) {
            $relative = $template->getRelativePathname();
            $this->filesystem->dumpFile($outputDir . '/' . $relative, strtr($template->getContents(), $replacements));
            $written[] = $relative;
        }

        foreach (self::EXECUTABLES as $executable) {
            $this->filesystem->chmod($outputDir . '/' . $executable, 0755);
        }

        $candidates = 'docs/strangler-candidates.md';
        $this->filesystem->dumpFile($outputDir . '/' . $candidates, $this->candidates($project, $options, $scan));
        $written[] = $candidates;

        sort($written);

        return $written;
    }

    private function candidates(ProjectInfo $project, KitOptions $options, PatternScan $scan): string
    {
        $lines = [
            sprintf('# Strangler candidates for %s', $project->name),
            '',
            sprintf(
                'Fixed, hand-rolled patterns found in %d files, most frequent first. Each one is replaced by a '
                . 'maintained component inside `%s`, one area of the application at a time. Pick a pattern with '
                . 'many occurrences in few files first: the win is large and the blast radius small.',
                $scan->scannedFiles,
                $options->newDir,
            ),
        ];

        if ($scan->usages === []) {
            $lines[] = '';
            $lines[] = 'No known pattern was found.';
        }

        foreach ($scan->usages as $usage) {
            $lines[] = '';
            $lines[] = sprintf('## %s', $usage->pattern->title);
            $lines[] = '';
            $lines[] = sprintf(
                '%d occurrences in %d files. Replace with **%s** (%s).',
                $usage->occurrences,
                count($usage->files),
                $usage->pattern->component,
                $usage->pattern->replacement,
            );
            $lines[] = '';
            $lines[] = '| File | Occurrences |';
            $lines[] = '|---|---|';
            foreach (array_slice($usage->files, 0, 15, true) as $file => $count) {
                $lines[] = sprintf('| `%s` | %d |', $file, $count);
            }

            if (count($usage->files) > 15) {
                $lines[] = sprintf('| ... and %d more files | |', count($usage->files) - 15);
            }
        }

        return implode("\n", $lines) . "\n";
    }
}
