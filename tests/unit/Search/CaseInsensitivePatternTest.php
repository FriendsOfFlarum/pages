<?php

/*
 * This file is part of fof/pages.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Pages\Tests\unit\Search;

use FoF\Pages\Search\CaseInsensitivePattern;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CaseInsensitivePatternTest extends TestCase
{
    /**
     * No code point above this one has a simple case mapping, pinned by no_code_point_above_the_bound_has_a_case_mapping.
     */
    private const HIGHEST_CASED_CODE_POINT = 0x1E943;

    private const CASE_MAPPINGS = [MB_CASE_LOWER_SIMPLE, MB_CASE_UPPER_SIMPLE, MB_CASE_TITLE_SIMPLE, MB_CASE_FOLD_SIMPLE];

    /**
     * @var array<string, list<string>>|null
     */
    private static ?array $closures = null;

    /**
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('caseVariantsProvider')]
    public function a_character_has_every_case_variant_connected_to_it(string $character, array $expected): void
    {
        $this->assertEqualsCanonicalizing($expected, CaseInsensitivePattern::caseVariants($character));
    }

    /**
     * @return array<string, array{character: string, expected: list<string>}>
     */
    public static function caseVariantsProvider(): array
    {
        return [
            'lowercase sigma'      => ['character' => 'σ', 'expected' => ['σ', 'ς', 'Σ']],
            'final sigma'          => ['character' => 'ς', 'expected' => ['σ', 'ς', 'Σ']],
            'capital sigma'        => ['character' => 'Σ', 'expected' => ['σ', 'ς', 'Σ']],
            'sharp s'              => ['character' => 'ß', 'expected' => ['ß', 'ẞ']],
            'capital sharp s'      => ['character' => 'ẞ', 'expected' => ['ß', 'ẞ']],
            'dotted and dotless i' => ['character' => 'i', 'expected' => ['i', 'I', 'İ', 'ı']],
            'capital dotted i'     => ['character' => 'İ', 'expected' => ['i', 'I', 'İ', 'ı']],
            'kelvin sign'          => ['character' => 'k', 'expected' => ['k', 'K', "\u{212A}"]],
            'long s'               => ['character' => 's', 'expected' => ['s', 'S', 'ſ']],
            'accented letter'      => ['character' => 'é', 'expected' => ['é', 'É']],
            'titlecase digraph'    => ['character' => 'ǅ', 'expected' => ['Ǆ', 'ǅ', 'ǆ']],
            'han character'        => ['character' => '漢', 'expected' => ['漢']],
            'emoji'                => ['character' => '😀', 'expected' => ['😀']],
            'digit'                => ['character' => '1', 'expected' => ['1']],
        ];
    }

    #[Test]
    #[DataProvider('globProvider')]
    public function glob_matches_the_query_anywhere_in_any_case(string $query, string $expected): void
    {
        $this->assertSame($expected, CaseInsensitivePattern::glob($query));
    }

    /**
     * @return array<string, array{query: string, expected: string}>
     */
    public static function globProvider(): array
    {
        return [
            'cased letters become classes'      => ['query' => 'ΣΑΣ', 'expected' => '*[Σςσ][Αα][Σςσ]*'],
            'wildcards and brackets are quoted' => ['query' => '*?[]', 'expected' => '*[*][?][[]]*'],
            'other characters stay literal'     => ['query' => '50% ^-\\漢😀', 'expected' => '*50% ^-\\漢😀*'],
        ];
    }

    #[Test]
    #[DataProvider('posixRegexProvider')]
    public function posix_regex_matches_the_query_in_any_case(string $query, string $expected): void
    {
        $this->assertSame($expected, CaseInsensitivePattern::posixRegex($query));
    }

    /**
     * @return array<string, array{query: string, expected: string}>
     */
    public static function posixRegexProvider(): array
    {
        return [
            'cased letters become classes'  => ['query' => 'ΣΑΣ', 'expected' => '[Σςσ][Αα][Σςσ]'],
            'ascii punctuation is escaped'  => ['query' => '.^$*+?()[]{}|\\-%_', 'expected' => '\.\^\$\*\+\?\(\)\[\]\{\}\|\\\\\-\%\_'],
            'other characters stay literal' => ['query' => '50 漢😀«»', 'expected' => '50 漢😀«»'],
        ];
    }

    #[Test]
    public function every_closure_equals_the_one_built_from_all_mappings(): void
    {
        $closures = self::closuresFromAllMappings();
        $mismatches = [];

        for ($codePoint = 0; $codePoint <= self::HIGHEST_CASED_CODE_POINT; $codePoint++) {
            $character = mb_chr($codePoint);

            if ($character === false) {
                continue;
            }

            $expected = $closures[$character] ?? [$character];
            $actual = CaseInsensitivePattern::caseVariants($character);

            if ($actual !== $expected) {
                $mismatches[] = sprintf('U+%04X: expected %s, got %s', $codePoint, implode(' ', $expected), implode(' ', $actual));
            }
        }

        $this->assertSame([], $mismatches);
    }

    #[Test]
    public function no_case_class_contains_a_character_special_inside_a_class(): void
    {
        $special = [']', '^', '-', '[', '*', '?', '\\'];
        $unsafe = [];

        foreach (self::closuresFromAllMappings() as $closure) {
            if (array_intersect($closure, $special) !== []) {
                $unsafe[] = implode(' ', $closure);
            }
        }

        $this->assertSame([], $unsafe);
    }

    #[Test]
    public function no_code_point_above_the_bound_has_a_case_mapping(): void
    {
        $cased = [];

        for ($codePoint = self::HIGHEST_CASED_CODE_POINT + 1; $codePoint <= 0x10FFFF; $codePoint++) {
            $character = mb_chr($codePoint);

            foreach (self::CASE_MAPPINGS as $mapping) {
                if (mb_convert_case($character, $mapping) !== $character) {
                    $cased[] = sprintf('U+%04X', $codePoint);
                }
            }
        }

        $this->assertSame([], $cased);
        $this->assertArrayHasKey(mb_chr(self::HIGHEST_CASED_CODE_POINT), self::closuresFromAllMappings());
    }

    /**
     * Links every cased character to its mappings in both directions and returns the closure of each.
     *
     * @return array<string, list<string>>
     */
    private static function closuresFromAllMappings(): array
    {
        if (self::$closures !== null) {
            return self::$closures;
        }

        $links = [];

        for ($codePoint = 0; $codePoint <= self::HIGHEST_CASED_CODE_POINT; $codePoint++) {
            $character = mb_chr($codePoint);

            if ($character === false) {
                continue;
            }

            foreach (self::CASE_MAPPINGS as $mapping) {
                $mapped = mb_convert_case($character, $mapping);

                if ($mapped !== $character) {
                    $links[$character][] = $mapped;
                    $links[$mapped][] = $character;
                }
            }
        }

        $closures = [];

        foreach (array_keys($links) as $character) {
            $closure = [$character];

            for ($index = 0; $index < count($closure); $index++) {
                foreach ($links[$closure[$index]] as $linked) {
                    if (!in_array($linked, $closure, true)) {
                        $closure[] = $linked;
                    }
                }
            }

            usort($closure, fn (string $first, string $second) => mb_ord($first) <=> mb_ord($second));
            $closures[$character] = $closure;
        }

        return self::$closures = $closures;
    }
}
