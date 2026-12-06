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

use Flarum\Search\AbstractFulltextFilter;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\SearchState;

/**
 * @extends AbstractFulltextFilter<DatabaseSearchState>
 */
class FulltextFilter extends AbstractFulltextFilter
{
    public function search(SearchState $state, string $value): void
    {
        $query = $state->getQuery();

        match ($query->getConnection()->getDriverName()) {
            'sqlite' => $query->whereRaw($query->getGrammar()->wrap('pages.title').' GLOB ?', [$this->caseInsensitiveGlob($value)]),
            'pgsql'  => $query->where('pages.title', 'ilike', '%'.$this->escapeLikeString($value).'%'),
            default  => $query->where('pages.title', 'like', '%'.$this->escapeLikeString($value).'%'),
        };
    }

    /**
     * SQLite's LIKE and LOWER() fold only ASCII, so the substring match runs on the
     * case-sensitive GLOB with every cased character widened to a class of its variants.
     */
    protected function caseInsensitiveGlob(string $value): string
    {
        $pattern = '';

        foreach (mb_str_split($value) as $character) {
            $upper = mb_convert_case($character, MB_CASE_UPPER_SIMPLE);
            $variants = array_unique([
                $character,
                mb_convert_case($character, MB_CASE_LOWER_SIMPLE),
                $upper,
                mb_convert_case($upper, MB_CASE_LOWER_SIMPLE),
                mb_convert_case($character, MB_CASE_TITLE_SIMPLE),
            ]);

            // A cased character never has `^`, `-` or `]` among its variants, so no class can negate or range.
            $pattern .= match (true) {
                count($variants) > 1                        => '['.implode('', $variants).']',
                in_array($character, ['*', '?', '['], true) => "[$character]",
                default                                     => $character,
            };
        }

        return "*$pattern*";
    }

    protected function escapeLikeString(string $string): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $string);
    }
}
