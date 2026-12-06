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
        $value = $this->escapeLikeString($value);

        match ($query->getConnection()->getDriverName()) {
            'pgsql' => $query->where('pages.title', 'ilike', "%$value%"),
            // SQLite's LIKE has no default escape character, unlike MySQL and PostgreSQL.
            'sqlite' => $query->whereRaw('LOWER('.$query->getGrammar()->wrap('pages.title').') LIKE ? ESCAPE ?', ['%'.strtolower($value).'%', '\\']),
            default => $query->where('pages.title', 'like', "%$value%"),
        };
    }

    protected function escapeLikeString(string $string): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $string);
    }
}
