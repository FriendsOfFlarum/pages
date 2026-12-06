<?php

/*
 * This file is part of fof/pages.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Pages\Search;

/**
 * Case-insensitive substring patterns that do not depend on the database's locale:
 * every character of the query is widened to a class of all its case variants.
 */
final class CaseInsensitivePattern
{
    private const CASE_MAPPINGS = [MB_CASE_LOWER_SIMPLE, MB_CASE_UPPER_SIMPLE, MB_CASE_TITLE_SIMPLE, MB_CASE_FOLD_SIMPLE];

    /**
     * Case variants that map towards the key but that no chain of mappings from the key reaches.
     * Every other member of their closure reaches the key, so one lookup completes it. Pinned by
     * CaseInsensitivePatternTest, which compares every closure with one built from all mappings.
     */
    private const REVERSE_CASE_VARIANTS = [
        'i' => ["\u{0130}", "\u{0131}"], // latin capital letter i with dot above, latin small letter dotless i
        'k' => ["\u{212A}"], // kelvin sign
        's' => ["\u{017F}"], // latin small letter long s
        'ß' => ["\u{1E9E}"], // latin capital letter sharp s
        'å' => ["\u{212B}"], // angstrom sign
        'ΐ' => ["\u{1FD3}"], // greek small letter iota with dialytika and oxia
        'ΰ' => ["\u{1FE3}"], // greek small letter upsilon with dialytika and oxia
        'β' => ["\u{03D0}"], // greek beta symbol
        'ε' => ["\u{03F5}"], // greek lunate epsilon symbol
        'θ' => ["\u{03D1}", "\u{03F4}"], // greek theta symbol, greek capital theta symbol
        'ι' => ["\u{0345}", "\u{1FBE}"], // combining greek ypogegrammeni, greek prosgegrammeni
        'κ' => ["\u{03F0}"], // greek kappa symbol
        'μ' => ["\u{00B5}"], // micro sign
        'π' => ["\u{03D6}"], // greek pi symbol
        'ρ' => ["\u{03F1}"], // greek rho symbol
        'σ' => ["\u{03C2}"], // greek small letter final sigma
        'φ' => ["\u{03D5}"], // greek phi symbol
        'ω' => ["\u{2126}"], // ohm sign
        'в' => ["\u{1C80}"], // cyrillic small letter rounded ve
        'д' => ["\u{1C81}"], // cyrillic small letter long-legged de
        'о' => ["\u{1C82}"], // cyrillic small letter narrow o
        'с' => ["\u{1C83}"], // cyrillic small letter wide es
        'т' => ["\u{1C84}", "\u{1C85}"], // cyrillic small letter tall te, cyrillic small letter three-legged te
        'ъ' => ["\u{1C86}"], // cyrillic small letter tall hard sign
        'ѣ' => ["\u{1C87}"], // cyrillic small letter tall yat
        'ṡ' => ["\u{1E9B}"], // latin small letter long s with dot above
        'ꙋ' => ["\u{1C88}"], // cyrillic small letter unblended uk
        'ﬆ' => ["\u{FB05}"], // latin small ligature long s t
    ];

    /**
     * A SQLite GLOB pattern. No case class contains `]`, `^`, `-` or `[`, so none can negate or form a range.
     */
    public static function glob(string $value): string
    {
        $pattern = '';

        foreach (mb_str_split($value) as $character) {
            $variants = self::caseVariants($character);

            $pattern .= match (true) {
                count($variants) > 1                        => '['.implode('', $variants).']',
                in_array($character, ['*', '?', '['], true) => "[$character]",
                default                                     => $character,
            };
        }

        return "*$pattern*";
    }

    /**
     * An unanchored PostgreSQL regular expression for the `~` operator.
     */
    public static function posixRegex(string $value): string
    {
        $pattern = '';

        foreach (mb_str_split($value) as $character) {
            $variants = self::caseVariants($character);

            $pattern .= match (true) {
                count($variants) > 1                                 => '['.implode('', $variants).']',
                strlen($character) === 1 && ctype_punct($character) => '\\'.$character,
                default                                              => $character,
            };
        }

        return $pattern;
    }

    /**
     * Every character connected to the given one by any chain of simple case mappings, in code point order.
     *
     * @return list<string>
     */
    public static function caseVariants(string $character): array
    {
        $variants = [$character];

        for ($index = 0; $index < count($variants); $index++) {
            $linked = self::REVERSE_CASE_VARIANTS[$variants[$index]] ?? [];

            foreach (self::CASE_MAPPINGS as $mapping) {
                $linked[] = mb_convert_case($variants[$index], $mapping);
            }

            foreach ($linked as $variant) {
                if (!in_array($variant, $variants, true)) {
                    $variants[] = $variant;
                }
            }
        }

        usort($variants, fn (string $first, string $second) => mb_ord($first) <=> mb_ord($second));

        return $variants;
    }
}
