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
use FoF\Pages\Page;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends AbstractFulltextFilter<DatabaseSearchState>
 *
 * @internal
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

        if ($this->isUnmatchable($value)) {
            $query->whereRaw('0 = 1');

            return;
        }

        $driver = $query->getConnection()->getDriverName();

        match ($driver) {
            'mysql', 'mariadb' => $this->matchLike($query, $value),
            'pgsql'            => $this->matchPostgres($query, $value),
            'sqlite'           => $this->matchSqlite($query, $value),
            default            => throw new \RuntimeException("Page search does not support the $driver database driver."),
        };
    }

    protected function isUnmatchable(string $value): bool
    {
        return !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0");
    }

    /**
     * @param Builder<Page> $query
     */
    protected function matchLike(Builder $query, string $value): void
    {
        $query->whereLike('pages.title', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $value).'%');
    }

    /**
     * The pattern matches one title character per query character, so a longer query cannot match.
     *
     * @param Builder<Page> $query
     */
    protected function matchPostgres(Builder $query, string $value): void
    {
        if (mb_strlen($value) > Page::TITLE_MAX_LENGTH) {
            $query->whereRaw('0 = 1');

            return;
        }

        $query->whereRaw($query->getGrammar()->wrap('pages.title').' ~ ?', [CaseInsensitivePattern::posixRegex($value)]);
    }

    /**
     * The pattern matches one title character per query character, so a longer query cannot match.
     *
     * @param Builder<Page> $query
     */
    protected function matchSqlite(Builder $query, string $value): void
    {
        if (mb_strlen($value) > Page::TITLE_MAX_LENGTH) {
            $query->whereRaw('0 = 1');

            return;
        }

        $query->whereRaw($query->getGrammar()->wrap('pages.title').' GLOB ?', [CaseInsensitivePattern::glob($value)]);
    }
}
