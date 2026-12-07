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

use Flarum\Group\Group;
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
            1 => 'House rules',
            2 => 'About us',
            3 => 'Collège',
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
                ['id' => 102, 'title' => 'Moderator rules', 'slug' => 'moderator-rules', 'content' => '<t>Moderators</t>', 'is_hidden' => false, 'is_restricted' => true],
            ],
        ]);
    }

    /**
     * @param list<int> $expectedIds
     */
    #[Test]
    #[DataProvider('visibilityProvider')]
    public function it_lists_the_visible_pages_whose_title_contains_the_query(?int $authenticatedAs, string $query, array $expectedIds): void
    {
        $this->assertEqualsCanonicalizing($expectedIds, array_merge(...$this->searchPages($authenticatedAs, $query)));
    }

    /**
     * Hidden pages need `fof-pages.viewHidden` and restricted pages `fof-pages.viewRestricted`, which
     * only the admin has here.
     *
     * @return array<string, array{authenticatedAs: int|null, query: string, expectedIds: list<int>}>
     */
    public static function visibilityProvider(): array
    {
        return [
            'admin finds a hidden page by substring'           => ['authenticatedAs' => 1, 'query' => 'ules', 'expectedIds' => [1, 101, 102]],
            'member does not find a hidden page'               => ['authenticatedAs' => 2, 'query' => 'ules', 'expectedIds' => [1]],
            'guest does not find a hidden page'                => ['authenticatedAs' => null, 'query' => 'ules', 'expectedIds' => [1]],
            'admin matches ascii in any case'                  => ['authenticatedAs' => 1, 'query' => 'HOUSE', 'expectedIds' => [1]],
            'guest matches ascii in any case'                  => ['authenticatedAs' => null, 'query' => 'house', 'expectedIds' => [1]],
            'empty query lists every page to the admin'        => ['authenticatedAs' => 1, 'query' => '', 'expectedIds' => [...range(1, 3), 101, 102]],
            'empty query lists only visible pages to a member' => ['authenticatedAs' => 2, 'query' => '', 'expectedIds' => range(1, 3)],
            'empty query lists only visible pages to a guest'  => ['authenticatedAs' => null, 'query' => '', 'expectedIds' => range(1, 3)],
        ];
    }

    /**
     * @param list<string> $permissions
     * @param list<int>    $expectedIds
     */
    #[Test]
    #[DataProvider('restrictedPageProvider')]
    public function it_finds_a_restricted_page_only_for_actors_allowed_to_view_restricted_pages(?int $authenticatedAs, array $permissions, array $expectedIds): void
    {
        $this->prepareDatabase([
            'group_permission' => array_map(fn (string $permission) => ['group_id' => Group::MEMBER_ID, 'permission' => $permission], $permissions),
        ]);

        $this->assertEqualsCanonicalizing($expectedIds, array_merge(...$this->searchPages($authenticatedAs, 'rules')));
    }

    /**
     * @return array<string, array{authenticatedAs: int|null, permissions: list<string>, expectedIds: list<int>}>
     */
    public static function restrictedPageProvider(): array
    {
        return [
            'admin'                             => ['authenticatedAs' => 1, 'permissions' => [], 'expectedIds' => [1, 101, 102]],
            'member allowed to view restricted' => ['authenticatedAs' => 2, 'permissions' => ['fof-pages.viewRestricted'], 'expectedIds' => [1, 102]],
            'member'                            => ['authenticatedAs' => 2, 'permissions' => [], 'expectedIds' => [1]],
            'guest'                             => ['authenticatedAs' => null, 'permissions' => [], 'expectedIds' => [1]],
        ];
    }

    /**
     * @param list<int> $expectedIds
     */
    #[Test]
    #[DataProvider('caseQueryProvider')]
    public function it_matches_the_query_ignoring_ascii_case(string $query, array $expectedIds): void
    {
        $this->assertEqualsCanonicalizing($expectedIds, array_merge(...$this->searchPages(1, $query)));
    }

    /**
     * @return array<string, array{query: string, expectedIds: list<int>}>
     */
    public static function caseQueryProvider(): array
    {
        return [
            'uppercase query matches mixed case'                 => ['query' => 'RULES', 'expectedIds' => [1, 101, 102]],
            'lowercase query matches mixed case'                 => ['query' => 'about', 'expectedIds' => [2]],
            'non-ascii query matches the title in the same case' => ['query' => 'lège', 'expectedIds' => [3]],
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
