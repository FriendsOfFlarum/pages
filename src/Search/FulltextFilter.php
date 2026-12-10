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

use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\Search\AbstractFulltextFilter;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\SearchState;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends AbstractFulltextFilter<DatabaseSearchState>
 *
 * @internal
 */
class FulltextFilter extends AbstractFulltextFilter
{
    // The title's maximum length; also keeps the LIKE pattern far below SQLite's 50,000-byte limit.
    protected const int MAX_LENGTH = 200;

    public function __construct(
        protected TranslatorInterface $translator,
    ) {
    }

    public function search(SearchState $state, string $value): void
    {
        if (mb_strlen($value) > static::MAX_LENGTH) {
            throw new ValidationException([
                'message' => $this->translator->trans('fof-pages.api.search_too_long_message'),
            ]);
        }

        $query = $state->getQuery();
        $column = $query->qualifyColumn('title');
        $pattern = '%'.addcslashes($value, '\\%_').'%';

        // Remove once the core release with flarum/framework#5695 is the minimum.
        if ($query->getConnection()->getDriverName() === 'sqlite' && !class_exists('Flarum\\Database\\SQLite\\SQLiteGrammar')) {
            $this->sqliteLike($query, $column, $pattern);

            return;
        }

        $this->like($query, $column, $pattern);
    }

    protected function like(Builder $query, string $column, string $pattern): void
    {
        $query->whereLike($column, $pattern);
    }

    /**
     * SQLite has no default LIKE escape character.
     */
    protected function sqliteLike(Builder $query, string $column, string $pattern): void
    {
        $query->whereRaw($query->getGrammar()->wrap($column).' like ? escape char(92)', [$pattern]);
    }
}
