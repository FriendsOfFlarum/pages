<?php

/*
 * This file is part of fof/pages.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Pages\Tests\integration\api;

use Flarum\Testing\integration\TestCase;
use FoF\Pages\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class SearchPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-pages');

        $this->prepareDatabase([
            Page::class => [
                ['id' => 1, 'title' => 'House rules', 'slug' => 'house-rules', 'content' => '<t>Rules</t>', 'is_hidden' => false],
                ['id' => 2, 'title' => 'About us', 'slug' => 'about', 'content' => '<t>About</t>', 'is_hidden' => false],
                ['id' => 3, 'title' => 'Rules archive', 'slug' => 'rules-archive', 'content' => '<t>Archive</t>', 'is_hidden' => true],
            ],
        ]);
    }

    #[Test]
    public function query_returns_only_pages_whose_title_contains_it(): void
    {
        $response = $this->send(
            $this->request('GET', '/api/pages', ['authenticatedAs' => 1])->withQueryParams(['filter' => ['q' => 'ules']])
        );

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEqualsCanonicalizing([1, 3], $this->ids($response->getBody()));
    }

    #[Test]
    public function query_matches_a_title_in_any_case(): void
    {
        $response = $this->send(
            $this->request('GET', '/api/pages', ['authenticatedAs' => 1])->withQueryParams(['filter' => ['q' => 'HOUSE']])
        );

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEquals([1], $this->ids($response->getBody()));
    }

    #[Test]
    public function percent_in_query_matches_only_a_literal_percent(): void
    {
        $this->prepareDatabase([
            Page::class => [
                ['id' => 4, 'title' => '50% off', 'slug' => 'sale', 'content' => '<t>Sale</t>', 'is_hidden' => false],
                ['id' => 5, 'title' => '500 errors', 'slug' => 'errors', 'content' => '<t>Errors</t>', 'is_hidden' => false],
            ],
        ]);

        $response = $this->send(
            $this->request('GET', '/api/pages', ['authenticatedAs' => 1])->withQueryParams(['filter' => ['q' => '50%']])
        );

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEquals([4], $this->ids($response->getBody()));
    }

    #[Test]
    public function underscore_in_query_matches_only_a_literal_underscore(): void
    {
        $this->prepareDatabase([
            Page::class => [
                ['id' => 6, 'title' => 'snake_case', 'slug' => 'snake-case', 'content' => '<t>Snake</t>', 'is_hidden' => false],
                ['id' => 7, 'title' => 'snakeXcase', 'slug' => 'snake-x-case', 'content' => '<t>Decoy</t>', 'is_hidden' => false],
            ],
        ]);

        $response = $this->send(
            $this->request('GET', '/api/pages', ['authenticatedAs' => 1])->withQueryParams(['filter' => ['q' => 'e_c']])
        );

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEquals([6], $this->ids($response->getBody()));
    }

    #[Test]
    #[DataProvider('nonAsciiCaseQueries')]
    public function query_matches_a_non_ascii_title_in_any_case(string $query, int $expectedId): void
    {
        $this->prepareDatabase([
            Page::class => [
                ['id' => 301, 'title' => 'École des fans', 'slug' => 'ecole', 'content' => '<t>École</t>', 'is_hidden' => false],
                ['id' => 302, 'title' => 'Ärger im Forum', 'slug' => 'aerger', 'content' => '<t>Ärger</t>', 'is_hidden' => false],
                ['id' => 303, 'title' => 'Collège', 'slug' => 'college', 'content' => '<t>Collège</t>', 'is_hidden' => false],
            ],
        ]);

        $response = $this->send(
            $this->request('GET', '/api/pages', ['authenticatedAs' => 1])->withQueryParams(['filter' => ['q' => $query]])
        );

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEquals([$expectedId], $this->ids($response->getBody()));
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function nonAsciiCaseQueries(): array
    {
        return [
            'lowercase accented initial' => ['école', 301],
            'lowercase umlaut initial'   => ['ärger', 302],
            'uppercase umlaut query'     => ['ÄRGER', 302],
        ];
    }

    #[Test]
    #[DataProvider('patternCharacterQueries')]
    public function pattern_characters_in_query_match_only_themselves(string $query, int $expectedId): void
    {
        $this->prepareDatabase([
            Page::class => [
                ['id' => 311, 'title' => 'C* primer', 'slug' => 'c-star', 'content' => '<t>C</t>', 'is_hidden' => false],
                ['id' => 312, 'title' => 'Cxx primer', 'slug' => 'cxx', 'content' => '<t>C</t>', 'is_hidden' => false],
                ['id' => 313, 'title' => 'Why?', 'slug' => 'why', 'content' => '<t>Why</t>', 'is_hidden' => false],
                ['id' => 314, 'title' => 'Whys', 'slug' => 'whys', 'content' => '<t>Whys</t>', 'is_hidden' => false],
                ['id' => 315, 'title' => '[draft] Notes', 'slug' => 'draft-notes', 'content' => '<t>Draft</t>', 'is_hidden' => false],
                ['id' => 316, 'title' => 'd', 'slug' => 'd', 'content' => '<t>d</t>', 'is_hidden' => false],
                ['id' => 319, 'title' => 'draft] memo', 'slug' => 'draft-memo', 'content' => '<t>Memo</t>', 'is_hidden' => false],
                ['id' => 317, 'title' => 'x^2', 'slug' => 'x-squared', 'content' => '<t>x</t>', 'is_hidden' => false],
                ['id' => 318, 'title' => 'x2', 'slug' => 'x2', 'content' => '<t>x</t>', 'is_hidden' => false],
            ],
        ]);

        $response = $this->send(
            $this->request('GET', '/api/pages', ['authenticatedAs' => 1])->withQueryParams(['filter' => ['q' => $query]])
        );

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEquals([$expectedId], $this->ids($response->getBody()));
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function patternCharacterQueries(): array
    {
        return [
            'asterisk'      => ['C*', 311],
            'question mark' => ['y?', 313],
            'brackets'      => ['[draft]', 315],
            'caret'         => ['^2', 317],
        ];
    }

    #[Test]
    public function without_query_every_page_is_listed(): void
    {
        $response = $this->send($this->request('GET', '/api/pages', ['authenticatedAs' => 1]));

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEqualsCanonicalizing([1, 2, 3], $this->ids($response->getBody()));
    }

    #[Test]
    public function query_does_not_reveal_a_hidden_page_to_a_guest(): void
    {
        $response = $this->send(
            $this->request('GET', '/api/pages')->withQueryParams(['filter' => ['q' => 'ules']])
        );

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEquals([1], $this->ids($response->getBody()));
    }

    #[Test]
    public function following_next_links_without_total_lists_every_match_once(): void
    {
        $this->prepareDatabase([
            Page::class => [
                ...array_map(
                    fn (int $id) => ['id' => $id, 'title' => "Chapter $id", 'slug' => "chapter-$id", 'content' => '<t>Chapter</t>', 'is_hidden' => false],
                    range(101, 145)
                ),
                ['id' => 200, 'title' => 'Glossary', 'slug' => 'glossary', 'content' => '<t>Glossary</t>', 'is_hidden' => false],
            ],
        ]);

        $query = ['filter' => ['q' => 'Chapter'], 'page' => ['offset' => 0, 'total' => 0]];
        $ids = [];
        $pageSizes = [];

        // One request more than there are pages, so a next link past the last one shows as an extra entry.
        while ($query !== null && count($pageSizes) < 4) {
            $response = $this->send($this->request('GET', '/api/pages', ['authenticatedAs' => 1])->withQueryParams($query));
            $body = (string) $response->getBody();

            $this->assertEquals(200, $response->getStatusCode(), $body);

            $pageIds = $this->ids($body);
            $ids = [...$ids, ...$pageIds];
            $pageSizes[] = count($pageIds);

            $next = json_decode($body, true)['links']['next'] ?? null;
            $query = null;

            if ($next !== null) {
                parse_str((string) parse_url($next, PHP_URL_QUERY), $query);
            }
        }

        $this->assertSame([20, 20, 5], $pageSizes);

        sort($ids);
        $this->assertSame(range(101, 145), $ids);
    }

    /**
     * @return list<int>
     */
    protected function ids(string $body): array
    {
        return array_map(fn (array $page) => (int) $page['id'], json_decode($body, true)['data']);
    }
}
