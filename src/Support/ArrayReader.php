<?php

declare(strict_types=1);

namespace UpgradeScout\Support;

use JsonException;

/**
 * Typed, forgiving access to decoded JSON. Tool output is foreign data: a missing or
 * oddly typed key must degrade to a default instead of breaking the whole scan.
 */
final readonly class ArrayReader
{
    /**
     * @param array<array-key, mixed> $data
     */
    public function __construct(
        private array $data,
    ) {
    }

    public static function fromJson(string $json): self
    {
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return new self([]);
        }

        return new self(is_array($decoded) ? $decoded : []);
    }

    public function isEmpty(): bool
    {
        return $this->data === [];
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->data[$key] ?? null;

        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->data[$key] ?? null;

        return is_int($value) || (is_string($value) && is_numeric($value)) ? (int) $value : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->data[$key] ?? null;

        return is_bool($value) ? $value : $default;
    }

    public function child(string $key): self
    {
        $value = $this->data[$key] ?? null;

        return new self(is_array($value) ? $value : []);
    }

    /**
     * @return list<self>
     */
    public function children(string $key): array
    {
        return $this->child($key)->items();
    }

    /**
     * @return list<self>
     */
    public function items(): array
    {
        $items = [];
        foreach ($this->data as $value) {
            if (is_array($value)) {
                $items[] = new self($value);
            }
        }

        return $items;
    }

    /**
     * @return array<string, self>
     */
    public function map(): array
    {
        $map = [];
        foreach ($this->data as $key => $value) {
            if (is_array($value)) {
                $map[(string) $key] = new self($value);
            }
        }

        return $map;
    }

    /**
     * @return list<string>
     */
    public function strings(string $key): array
    {
        $strings = [];
        foreach ($this->child($key)->data as $value) {
            if (is_string($value)) {
                $strings[] = $value;
            }
        }

        return $strings;
    }

    /**
     * @return array<string, string>
     */
    public function stringMap(string $key): array
    {
        $map = [];
        foreach ($this->child($key)->data as $name => $value) {
            if (is_string($value)) {
                $map[(string) $name] = $value;
            }
        }

        return $map;
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_map(strval(...), array_keys($this->data));
    }
}
