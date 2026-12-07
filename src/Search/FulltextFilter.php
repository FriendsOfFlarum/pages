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
    protected const string TITLE_COLUMN = 'pages.title';

    /**
     * MySQL and MariaDB compare in the tables' case-insensitive collation; SQLite and PostgreSQL
     * fold case by locale or ASCII only, so they match a pattern of every case variant instead.
     */
    public function search(SearchState $state, string $value): void
    {
        $query = $state->getQuery();

        if ($this->isUnmatchable($value)) {
            $this->matchNothing($query);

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
     * The case patterns match one title character per query character, so a longer query cannot
     * match; rejecting it also keeps the built pattern bounded.
     */
    protected function longerThanAnyTitle(string $value): bool
    {
        return mb_strlen($value) > Page::TITLE_MAX_LENGTH;
    }

    /**
     * @param Builder<Page> $query
     */
    protected function matchLike(Builder $query, string $value): void
    {
        $query->whereLike(static::TITLE_COLUMN, '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $value).'%');
    }

    /**
     * @param Builder<Page> $query
     */
    protected function matchPostgres(Builder $query, string $value): void
    {
        if ($this->longerThanAnyTitle($value)) {
            $this->matchNothing($query);

            return;
        }

        $query->whereRaw($query->getGrammar()->wrap(static::TITLE_COLUMN).' ~ ?', [CaseInsensitivePattern::posixRegex($value)]);
    }

    /**
     * @param Builder<Page> $query
     */
    protected function matchSqlite(Builder $query, string $value): void
    {
        if ($this->longerThanAnyTitle($value)) {
            $this->matchNothing($query);

            return;
        }

        $query->whereRaw($query->getGrammar()->wrap(static::TITLE_COLUMN).' GLOB ?', [CaseInsensitivePattern::glob($value)]);
    }

    /**
     * @param Builder<Page> $query
     */
    protected function matchNothing(Builder $query): void
    {
        $query->whereRaw('0 = 1');
    }
}
