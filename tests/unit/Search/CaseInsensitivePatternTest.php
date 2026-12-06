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
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CaseInsensitivePatternTest extends TestCase
{
    protected const string ASCII_PUNCTUATION = '!"#$%&\'()*+,-./:;<=>?@[\]^_`{|}~';

    /**
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('caseVariantsProvider')]
    public function a_character_has_the_characters_with_the_same_simple_case_folding_as_variants(string $character, array $expected): void
    {
        $this->assertEqualsCanonicalizing($expected, CaseInsensitivePattern::caseVariants($character));
    }

    /**
     * @return array<string, array{character: string, expected: list<string>}>
     */
    public static function caseVariantsProvider(): array
    {
        return [
            'lowercase sigma'   => ['character' => 'σ', 'expected' => ['σ', 'ς', 'Σ']],
            'final sigma'       => ['character' => 'ς', 'expected' => ['σ', 'ς', 'Σ']],
            'capital sigma'     => ['character' => 'Σ', 'expected' => ['σ', 'ς', 'Σ']],
            'sharp s'           => ['character' => 'ß', 'expected' => ['ß', 'ẞ']],
            'capital sharp s'   => ['character' => 'ẞ', 'expected' => ['ß', 'ẞ']],
            'plain i'           => ['character' => 'i', 'expected' => ['i', 'I']],
            'capital dotted i'  => ['character' => 'İ', 'expected' => ['İ']],
            'dotless i'         => ['character' => 'ı', 'expected' => ['ı']],
            'kelvin sign'       => ['character' => "\u{212A}", 'expected' => ['k', 'K', "\u{212A}"]],
            'long s'            => ['character' => 'ſ', 'expected' => ['s', 'S', 'ſ']],
            'accented letter'   => ['character' => 'é', 'expected' => ['é', 'É']],
            'titlecase digraph' => ['character' => 'ǅ', 'expected' => ['Ǆ', 'ǅ', 'ǆ']],
            'han character'     => ['character' => '漢', 'expected' => ['漢']],
            'emoji'             => ['character' => '😀', 'expected' => ['😀']],
            'digit'             => ['character' => '1', 'expected' => ['1']],
        ];
    }

    /**
     * @param list<string> $matching
     * @param list<string> $notMatching
     */
    #[Test]
    #[DataProvider('titlesProvider')]
    public function a_glob_pattern_matches_the_titles_containing_the_query_in_any_case(string $query, array $matching, array $notMatching): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('pdo_sqlite is not installed.');
        }

        $statement = (new PDO('sqlite::memory:'))->prepare('SELECT ? GLOB ?');
        $pattern = CaseInsensitivePattern::glob($query);

        foreach ([...array_fill_keys($matching, 1), ...array_fill_keys($notMatching, 0)] as $title => $expected) {
            $statement->execute([(string) $title, $pattern]);

            $this->assertSame($expected, (int) $statement->fetchColumn(), "$query in $title");
        }
    }

    /**
     * PCRE stands in for PostgreSQL here: the pattern holds only literals, classes of literals and
     * ASCII punctuation behind a backslash, which both flavours read alike. SearchPagesTest runs it
     * on PostgreSQL.
     *
     * @param list<string> $matching
     * @param list<string> $notMatching
     */
    #[Test]
    #[DataProvider('titlesProvider')]
    public function a_posix_regex_matches_the_titles_containing_the_query_in_any_case(string $query, array $matching, array $notMatching): void
    {
        $pattern = '/'.CaseInsensitivePattern::posixRegex($query).'/u';

        foreach ([...array_fill_keys($matching, 1), ...array_fill_keys($notMatching, 0)] as $title => $expected) {
            $this->assertSame($expected, preg_match($pattern, (string) $title), "$query in $title");
        }
    }

    /**
     * @return array<string, array{query: string, matching: list<string>, notMatching: list<string>}>
     */
    public static function titlesProvider(): array
    {
        $rows = [
            'ascii in any case'          => ['query' => 'house', 'matching' => ['House rules', 'THE HOUSE', 'lighthouse'], 'notMatching' => ['Hose', 'hous']],
            'accents in any case'        => ['query' => 'école', 'matching' => ['École des fans', 'ÉCOLE'], 'notMatching' => ['ecole', 'Ecole']],
            'sigma in every form'        => ['query' => 'σας', 'matching' => ['ΣΑΣ', 'Σας', 'σασ'], 'notMatching' => ['σα', 'σαξ']],
            'sharp s in both cases'      => ['query' => 'ß', 'matching' => ['STRAẞE', 'Straße'], 'notMatching' => ['Strasse']],
            'plain i'                    => ['query' => 'istanbul', 'matching' => ['Istanbul', 'ISTANBUL'], 'notMatching' => ['İstanbul', 'ıstanbul']],
            'capital dotted i'           => ['query' => 'İstanbul', 'matching' => ['İSTANBUL'], 'notMatching' => ['Istanbul', 'istanbul', 'ıstanbul']],
            'dotless i'                  => ['query' => 'ısı', 'matching' => ['ısı'], 'notMatching' => ['ISI', 'isi', 'İsi']],
            'kelvin sign and long s'     => ['query' => 'ks', 'matching' => ["\u{212A}S", 'kſ', 'KS'], 'notMatching' => ['k s']],
            'han and emoji'              => ['query' => '漢字😀', 'matching' => ['漢字😀 tips'], 'notMatching' => ['漢字', '漢😀']],
            'brackets do not form class' => ['query' => '[ab]', 'matching' => ['[ab]', '[AB]'], 'notMatching' => ['a', 'b', '[a]']],
            'caret does not negate'      => ['query' => '[^a]', 'matching' => ['[^a]'], 'notMatching' => ['b', '[b]']],
            'hyphen does not form range' => ['query' => '[a-c]', 'matching' => ['[a-c]'], 'notMatching' => ['b', '[b]']],
        ];

        foreach (str_split('*?[]^-\.{}()|$+%_') as $character) {
            $rows["$character is literal"] = ['query' => "a{$character}b", 'matching' => ["a{$character}b", "xA{$character}By"], 'notMatching' => ['ab', 'axb', 'axyb']];
        }

        return $rows;
    }

    #[Test]
    public function every_character_has_the_characters_with_the_same_simple_case_folding_as_variants(): void
    {
        $groups = [];

        foreach (self::characters() as $character) {
            $folded = mb_convert_case($character, MB_CASE_FOLD_SIMPLE);

            if ($folded !== $character) {
                $groups[$folded] ??= [$folded];
                $groups[$folded][] = $character;
            }
        }

        $mismatches = [];

        foreach (self::characters() as $character) {
            $expected = $groups[mb_convert_case($character, MB_CASE_FOLD_SIMPLE)] ?? [$character];
            $actual = CaseInsensitivePattern::caseVariants($character);

            sort($expected);
            sort($actual);

            if ($actual !== $expected) {
                $mismatches[] = sprintf('U+%04X: expected %s, got %s', mb_ord($character), implode(' ', $expected), implode(' ', $actual));
            }
        }

        // Fails when PHP's bundled Unicode data gains a case variant that no mapping reaches; add it to the table.
        $this->assertSame([], $mismatches);
    }

    #[Test]
    public function no_ascii_punctuation_has_a_case_variant(): void
    {
        foreach (str_split(self::ASCII_PUNCTUATION) as $character) {
            $this->assertSame([$character], CaseInsensitivePattern::caseVariants($character));
        }
    }

    /**
     * @return iterable<string>
     */
    protected static function characters(): iterable
    {
        for ($codePoint = 0; $codePoint <= 0x10FFFF; $codePoint++) {
            if ($codePoint < 0xD800 || $codePoint > 0xDFFF) {
                yield mb_chr($codePoint);
            }
        }
    }
}
