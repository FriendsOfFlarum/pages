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

use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use FoF\Pages\Page;
use Illuminate\Database\Eloquent\Factories\Sequence;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class SearchPagesTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-pages');

        $titles = [
            1  => 'House rules',
            2  => 'About us',
            3  => '50% off',
            4  => '500 errors',
            5  => 'snake_case',
            6  => 'snakeXcase',
            7  => 'C:\Users',
            8  => 'C:Users',
            9  => 'C* primer',
            10 => 'Cxx primer',
            11 => 'Why?',
            12 => 'Whys',
            13 => '[draft] Notes',
            14 => 'd',
            15 => 'draft] memo',
            16 => 'x^2',
            17 => 'x2',
            18 => '2nd edition',
            19 => 'Version 1.5',
            20 => 'Version 105',
            21 => 'École des fans',
            22 => 'Collège',
            23 => 'Ärger im Forum',
            24 => 'Οδυσσευς',
            25 => 'Οδυσσεια',
            26 => 'ΣΑΣ',
            27 => 'İstanbul',
        ];

        $this->prepareDatabase([
            User::class => [$this->normalUser()],
            Page::class => [
                ...array_map(
                    fn (int $id, string $title) => ['id' => $id, 'title' => $title, 'slug' => "page-$id", 'content' => '<t>Page</t>', 'is_hidden' => false],
                    array_keys($titles),
                    $titles
                ),
                ['id' => 101, 'title' => 'Rules archive', 'slug' => 'rules-archive', 'content' => '<t>Archive</t>', 'is_hidden' => true],
            ],
        ]);
    }

    /**
     * @param list<int> $expectedIds
     */
    #[Test]
    #[DataProvider('searchProvider')]
    public function it_lists_the_visible_pages_whose_title_contains_the_query(?int $authenticatedAs, string $query, array $expectedIds): void
    {
        $this->assertEqualsCanonicalizing($expectedIds, array_merge(...$this->searchPages($authenticatedAs, $query)));
    }

    /**
     * Hidden pages need `fof-pages.viewHidden`, which only the admin has. Every row asserts only what all
     * drivers match: MySQL's utf8mb4_unicode_ci also ignores accents and equates `ß` with `ss`, so decoys
     * differ from the match by more than that. Characters MySQL's collation does not fold (`ẞ`) are
     * covered by CaseInsensitivePatternTest.
     *
     * @return array<string, array{authenticatedAs: int|null, query: string, expectedIds: list<int>}>
     */
    public static function searchProvider(): array
    {
        return [
            'admin finds a hidden page by substring'           => ['authenticatedAs' => 1, 'query' => 'ules', 'expectedIds' => [1, 101]],
            'member does not find a hidden page'               => ['authenticatedAs' => 2, 'query' => 'ules', 'expectedIds' => [1]],
            'guest does not find a hidden page'                => ['authenticatedAs' => null, 'query' => 'ules', 'expectedIds' => [1]],
            'admin matches ascii in any case'                  => ['authenticatedAs' => 1, 'query' => 'HOUSE', 'expectedIds' => [1]],
            'guest matches ascii in any case'                  => ['authenticatedAs' => null, 'query' => 'house', 'expectedIds' => [1]],
            'empty query lists every page to the admin'        => ['authenticatedAs' => 1, 'query' => '', 'expectedIds' => [...range(1, 27), 101]],
            'empty query lists only visible pages to a member' => ['authenticatedAs' => 2, 'query' => '', 'expectedIds' => range(1, 27)],
            'empty query lists only visible pages to a guest'  => ['authenticatedAs' => null, 'query' => '', 'expectedIds' => range(1, 27)],
            'percent is literal'                               => ['authenticatedAs' => 1, 'query' => '50%', 'expectedIds' => [3]],
            'underscore is literal'                            => ['authenticatedAs' => 1, 'query' => 'e_c', 'expectedIds' => [5]],
            'backslash is literal'                             => ['authenticatedAs' => 1, 'query' => ':\U', 'expectedIds' => [7]],
            'asterisk is literal'                              => ['authenticatedAs' => 1, 'query' => 'C*', 'expectedIds' => [9]],
            'question mark is literal'                         => ['authenticatedAs' => 1, 'query' => 'y?', 'expectedIds' => [11]],
            'brackets are literal'                             => ['authenticatedAs' => 1, 'query' => '[draft]', 'expectedIds' => [13]],
            'caret is literal'                                 => ['authenticatedAs' => 1, 'query' => '^2', 'expectedIds' => [16]],
            'dot is literal'                                   => ['authenticatedAs' => 1, 'query' => '1.5', 'expectedIds' => [19]],
            'lowercase accented query matches uppercase'       => ['authenticatedAs' => null, 'query' => 'école', 'expectedIds' => [21]],
            'lowercase umlaut query matches uppercase'         => ['authenticatedAs' => null, 'query' => 'ärger', 'expectedIds' => [23]],
            'uppercase umlaut query matches mixed case'        => ['authenticatedAs' => null, 'query' => 'ÄRGER', 'expectedIds' => [23]],
            'capital sigma matches final sigma'                => ['authenticatedAs' => null, 'query' => 'ΟΔΥΣΣΕΥΣ', 'expectedIds' => [24]],
            'final sigma matches capital sigma'                => ['authenticatedAs' => null, 'query' => 'σας', 'expectedIds' => [26]],
            'dotted capital i matches plain i'                 => ['authenticatedAs' => null, 'query' => 'istanbul', 'expectedIds' => [27]],
        ];
    }

    #[Test]
    public function following_next_links_without_total_lists_every_match_once(): void
    {
        $this->app();

        $chapters = Page::factory()
            ->count(45)
            ->state(new Sequence(fn (Sequence $sequence) => ['title' => "Chapter {$sequence->index}"]))
            ->create();

        $responses = $this->searchPages(1, 'chapter');
        $ids = array_merge(...$responses);

        $this->assertGreaterThan(1, count($responses));
        $this->assertCount(45, $ids);
        $this->assertEqualsCanonicalizing($chapters->modelKeys(), $ids);
    }

    /**
     * Follows the next links of a search without total, as the page picker does.
     *
     * @return list<list<int>> the page ids of each response
     */
    protected function searchPages(?int $authenticatedAs, string $query): array
    {
        $queryParams = ['filter' => ['q' => $query], 'page' => ['total' => 0]];
        $responses = [];

        // Bounded so that a next link that never ends fails the assertions instead of hanging.
        while ($queryParams !== null && count($responses) < 50) {
            $response = $this->send(
                $this->request('GET', '/api/pages', $authenticatedAs === null ? [] : ['authenticatedAs' => $authenticatedAs])->withQueryParams($queryParams)
            );
            $body = json_decode((string) $response->getBody(), true);

            $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

            $responses[] = array_map(fn (array $page) => (int) $page['id'], $body['data']);
            $queryParams = null;

            if (isset($body['links']['next'])) {
                parse_str((string) parse_url($body['links']['next'], PHP_URL_QUERY), $queryParams);
            }
        }

        return $responses;
    }
}
