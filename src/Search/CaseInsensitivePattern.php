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
 * Case-insensitive substring patterns that do not depend on the database's locale: every character
 * of the query becomes a class of the characters with the same simple case folding, the equivalence
 * PCRE's /iu uses (UTS #18 RL1.5).
 */
class CaseInsensitivePattern
{
    /**
     * Characters whose simple case folding is the key but that neither the key nor its upper-, title-
     * or lowercase mapping is. Derived from the Unicode data bundled with PHP 8.3 (Unicode 15.0), 8.4
     * (16.0) and 8.5 (17.0); an entry a version does not fold to its key is dropped at runtime.
     */
    protected const array UNMAPPED_CASE_VARIANTS = [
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

    protected const array GLOB_WILDCARDS = ['*', '?', '['];

    protected const string ASCII_PUNCTUATION = '!"#$%&\'()*+,-./:;<=>?@[\]^_`{|}~';

    public static function glob(string $value): string
    {
        $pattern = static::characterClasses($value, fn (string $character) => in_array($character, static::GLOB_WILDCARDS, true) ? "[$character]" : $character);

        return "*$pattern*";
    }

    public static function posixRegex(string $value): string
    {
        return static::characterClasses($value, fn (string $character) => str_contains(static::ASCII_PUNCTUATION, $character) ? '\\'.$character : $character);
    }

    /**
     * The characters with the same simple case folding as the given one, in code point order.
     *
     * @return list<string>
     */
    public static function caseVariants(string $character): array
    {
        $folded = mb_convert_case($character, MB_CASE_FOLD_SIMPLE);

        $variants = array_unique(array_filter(
            [
                $folded,
                mb_convert_case($folded, MB_CASE_UPPER_SIMPLE),
                mb_convert_case($folded, MB_CASE_TITLE_SIMPLE),
                mb_convert_case($folded, MB_CASE_LOWER_SIMPLE),
                ...(static::UNMAPPED_CASE_VARIANTS[$folded] ?? []),
            ],
            fn (string $variant) => mb_convert_case($variant, MB_CASE_FOLD_SIMPLE) === $folded
        ));

        usort($variants, fn (string $first, string $second) => mb_ord($first) <=> mb_ord($second));

        return $variants;
    }

    /**
     * No case class contains ASCII punctuation, so none can negate, form a range or end early.
     *
     * @param callable(string): string $quote quotes a character that has no case variants
     */
    protected static function characterClasses(string $value, callable $quote): string
    {
        $pattern = '';

        foreach (mb_str_split($value) as $character) {
            $variants = static::caseVariants($character);

            $pattern .= count($variants) > 1 ? '['.implode('', $variants).']' : $quote($character);
        }

        return $pattern;
    }
}
