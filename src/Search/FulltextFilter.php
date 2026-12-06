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
     * The length of the title column and of PageResource's title field.
     */
    protected const int TITLE_MAX_LENGTH = 200;

    /**
     * MySQL and MariaDB compare in the tables' case-insensitive collation; SQLite and PostgreSQL
     * fold case by locale or ASCII only, so they match a pattern of every case variant instead.
     */
    public function search(SearchState $state, string $value): void
    {
        if ($value === '') {
            return;
        }

        $query = $state->getQuery();
        $driver = $query->getConnection()->getDriverName();

        $unmatchable = !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")
            // SQLite's and PostgreSQL's patterns match one title character per query character.
            || (in_array($driver, ['pgsql', 'sqlite'], true) && mb_strlen($value) > static::TITLE_MAX_LENGTH);

        if ($unmatchable) {
            $query->whereRaw('0 = 1');

            return;
        }

        $title = $query->getGrammar()->wrap('pages.title');

        match ($driver) {
            'mysql', 'mariadb' => $query->whereLike('pages.title', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $value).'%'),
            'pgsql'            => $query->whereRaw("$title ~ ?", [CaseInsensitivePattern::posixRegex($value)]),
            'sqlite'           => $query->whereRaw("$title GLOB ?", [CaseInsensitivePattern::glob($value)]),
            default            => throw new \RuntimeException("Page search does not support the $driver database driver."),
        };
    }
}
