<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Support;

use PHPUnit\Framework\Attributes\After;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Gives a test class throw-away directories that are removed after every test.
 */
trait TempDirectories
{
    /**
     * @var list<string>
     */
    private array $tempDirectories = [];

    #[After]
    protected function removeTempDirectories(): void
    {
        new Filesystem()->remove($this->tempDirectories);
        $this->tempDirectories = [];
    }

    protected function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/upgrade-scout-test-' . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        $this->tempDirectories[] = $dir;

        return $dir;
    }

    /**
     * @param array<string, string> $files relative path => content
     */
    protected function tempProject(array $files = []): string
    {
        $dir = $this->tempDir();
        $filesystem = new Filesystem();
        foreach ($files as $path => $content) {
            $filesystem->dumpFile($dir . '/' . $path, $content);
        }

        return $dir;
    }
}
