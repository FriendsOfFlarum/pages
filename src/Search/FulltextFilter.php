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
    /**
     * MySQL and MariaDB compare in the tables' case-insensitive collation; SQLite and PostgreSQL
     * fold case by locale or ASCII only, so they match a pattern of every case variant instead.
     */
    public function search(SearchState $state, string $value): void
    {
        $query = $state->getQuery();
        $title = $query->getGrammar()->wrap('pages.title');

        match ($query->getConnection()->getDriverName()) {
            'sqlite' => $query->whereRaw("$title GLOB ?", [CaseInsensitivePattern::glob($value)]),
            'pgsql'  => $query->whereRaw("$title ~ ?", [CaseInsensitivePattern::posixRegex($value)]),
            default  => $query->whereLike('pages.title', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $value).'%'),
        };
    }
}
