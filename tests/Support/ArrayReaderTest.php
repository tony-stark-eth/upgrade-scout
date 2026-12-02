<?php

declare(strict_types=1);

namespace UpgradeScout\Tests\Support;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UpgradeScout\Support\ArrayReader;

#[CoversClass(ArrayReader::class)]
final class ArrayReaderTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function unusableJson(): iterable
    {
        yield 'invalid json' => ['{not json'];
        yield 'empty string' => [''];
        yield 'scalar' => ['5'];
        yield 'null' => ['null'];
    }

    #[DataProvider('unusableJson')]
    public function testUnusableJsonBecomesAnEmptyReader(string $json): void
    {
        self::assertTrue(ArrayReader::fromJson($json)->isEmpty());
    }

    public function testValidJsonIsReadable(): void
    {
        $reader = ArrayReader::fromJson('{"a": 1}');

        self::assertFalse($reader->isEmpty());
        self::assertTrue($reader->has('a'));
        self::assertFalse($reader->has('b'));
    }

    public function testHasIsTrueForNullValues(): void
    {
        self::assertTrue(ArrayReader::fromJson('{"a": null}')->has('a'));
    }

    public function testStringConvertsScalars(): void
    {
        $reader = ArrayReader::fromJson('{"s": "x", "i": 5, "f": 1.5, "b": true, "n": null, "a": [1]}');

        self::assertSame('x', $reader->string('s'));
        self::assertSame('5', $reader->string('i'));
        self::assertSame('1.5', $reader->string('f'));
        self::assertSame('', $reader->string('b'));
        self::assertSame('d', $reader->string('n', 'd'));
        self::assertSame('d', $reader->string('a', 'd'));
        self::assertSame('d', $reader->string('missing', 'd'));
    }

    public function testIntAcceptsIntegersAndNumericStrings(): void
    {
        $reader = ArrayReader::fromJson('{"i": 7, "s": "8", "x": "abc", "f": 1.5, "a": []}');

        self::assertSame(7, $reader->int('i'));
        self::assertSame(8, $reader->int('s'));
        self::assertSame(3, $reader->int('x', 3));
        self::assertSame(3, $reader->int('f', 3));
        self::assertSame(0, $reader->int('missing'));
        self::assertSame(3, $reader->int('a', 3));
    }

    public function testBoolOnlyAcceptsBooleans(): void
    {
        $reader = ArrayReader::fromJson('{"t": true, "f": false, "s": "true"}');

        self::assertTrue($reader->bool('t'));
        self::assertFalse($reader->bool('f', true));
        self::assertTrue($reader->bool('s', true));
        self::assertFalse($reader->bool('missing'));
    }

    public function testChildReturnsNestedReaderOrEmpty(): void
    {
        $reader = ArrayReader::fromJson('{"o": {"k": "v"}, "s": "text"}');

        self::assertSame('v', $reader->child('o')->string('k'));
        self::assertTrue($reader->child('s')->isEmpty());
        self::assertTrue($reader->child('missing')->isEmpty());
    }

    public function testItemsAndChildrenSkipScalars(): void
    {
        $reader = ArrayReader::fromJson('{"list": [{"a": 1}, "skip", 3, {"a": 2}]}');

        $children = $reader->children('list');

        self::assertCount(2, $children);
        self::assertSame(2, $children[1]->int('a'));
        self::assertSame([], $reader->children('missing'));
    }

    public function testMapKeepsKeysAndSkipsScalars(): void
    {
        $map = ArrayReader::fromJson('{"x": {"a": 1}, "y": "skip", "z": {"a": 3}}')->map();

        self::assertSame(['x', 'z'], array_keys($map));
        self::assertSame(3, $map['z']->int('a'));
    }

    public function testStringsKeepsOnlyStrings(): void
    {
        $reader = ArrayReader::fromJson('{"l": ["a", 1, null, "b", ["c"]]}');

        self::assertSame(['a', 'b'], $reader->strings('l'));
        self::assertSame([], $reader->strings('missing'));
    }

    public function testStringMapKeepsOnlyStringValues(): void
    {
        $reader = ArrayReader::fromJson('{"m": {"a": "x", "b": 2, "c": "y"}}');

        self::assertSame([
            'a' => 'x',
            'c' => 'y',
        ], $reader->stringMap('m'));
    }

    public function testKeysAreStrings(): void
    {
        self::assertSame(['a', '0'], new ArrayReader([
            'a' => 1,
            0 => 2,
        ])->keys());
    }
}
