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
 *
 * @internal
 */
class FulltextFilter extends AbstractFulltextFilter
{
    public function search(SearchState $state, string $value): void
    {
        $query = $state->getQuery();
        $column = $query->qualifyColumn('title');
        $pattern = '%'.addcslashes($value, '\\%_').'%';

        // SQLite has no default LIKE escape character. Core names one itself from the release that
        // has flarum/framework#5695; drop this branch once that release is the minimum.
        if ($query->getConnection()->getDriverName() === 'sqlite' && ! class_exists('Flarum\\Database\\SQLite\\SQLiteGrammar')) {
            $query->whereRaw($query->getGrammar()->wrap($column).' like ? escape char(92)', [$pattern]);

            return;
        }

        $query->whereLike($column, $pattern);
    }
}
