<?php

declare(strict_types=1);

namespace UpgradeScout\Process;

final readonly class ProcessResult
{
    public function __construct(
        public int $exitCode,
        public string $stdout,
        public string $stderr,
        public bool $timedOut = false,
    ) {
    }

    /**
     * Tools print warnings before their JSON. Returns the text from the first line that
     * starts with the given character up to the end of the output.
     */
    public function payloadFrom(string $firstCharacter): string
    {
        $position = str_starts_with($this->stdout, $firstCharacter)
            ? 0
            : strpos($this->stdout, "\n" . $firstCharacter);

        return $position === false ? '' : ltrim(substr($this->stdout, $position));
    }

    /**
     * Why a tool gave no usable output, in words a report reader understands.
     */
    public function failureReason(): string
    {
        if ($this->timedOut) {
            return 'timed out';
        }

        $output = $this->stderr . $this->stdout;
        if (str_contains($output, 'Composer detected issues in your platform')) {
            return sprintf(
                'the project requires a newer PHP than the scanner runs (%s). This check loads the '
                . "project's autoloader and cannot run; build the image with a newer PHP_VERSION.",
                PHP_VERSION,
            );
        }

        return $this->errorExcerpt();
    }

    public function errorExcerpt(int $length = 400): string
    {
        $text = trim($this->stderr) !== '' ? trim($this->stderr) : trim($this->stdout);

        return mb_strimwidth($text, 0, $length, ' ...');
    }
}
