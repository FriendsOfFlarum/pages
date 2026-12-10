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

        $this->prepareDatabase([
            User::class => [$this->normalUser()],
            Page::class => [
                ['id' => 1, 'title' => 'House rules', 'slug' => 'page-1', 'content' => '<t>Page</t>', 'is_hidden' => false],
                ['id' => 2, 'title' => 'About us', 'slug' => 'page-2', 'content' => '<t>Page</t>', 'is_hidden' => false],
                ['id' => 3, 'title' => 'Collège', 'slug' => 'page-3', 'content' => '<t>Page</t>', 'is_hidden' => false],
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
     * Non-ASCII queries keep the title's case: whether the database folds non-ASCII case depends on the
     * driver, as in core's own search.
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
            'empty query lists every page to the admin'        => ['authenticatedAs' => 1, 'query' => '', 'expectedIds' => [1, 2, 3, 101, 102]],
            'empty query lists only visible pages to a member' => ['authenticatedAs' => 2, 'query' => '', 'expectedIds' => [1, 2, 3]],
            'empty query lists only visible pages to a guest'  => ['authenticatedAs' => null, 'query' => '', 'expectedIds' => [1, 2, 3]],
            'admin finds a non-ascii title in the same case'   => ['authenticatedAs' => 1, 'query' => 'lège', 'expectedIds' => [3]],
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
    #[DataProvider('wildcardProvider')]
    public function it_matches_like_wildcards_in_the_query_literally(string $query, array $expectedIds): void
    {
        $this->prepareDatabase([
            Page::class => [
                ['id' => 201, 'title' => '100% off', 'slug' => 'page-201', 'content' => '<t>Page</t>', 'is_hidden' => false],
                ['id' => 202, 'title' => '100 hot offers', 'slug' => 'page-202', 'content' => '<t>Page</t>', 'is_hidden' => false],
                ['id' => 203, 'title' => 'a_b notes', 'slug' => 'page-203', 'content' => '<t>Page</t>', 'is_hidden' => false],
                ['id' => 204, 'title' => 'axb notes', 'slug' => 'page-204', 'content' => '<t>Page</t>', 'is_hidden' => false],
                ['id' => 205, 'title' => 'c\\d path', 'slug' => 'page-205', 'content' => '<t>Page</t>', 'is_hidden' => false],
                ['id' => 206, 'title' => 'cd path', 'slug' => 'page-206', 'content' => '<t>Page</t>', 'is_hidden' => false],
            ],
        ]);

        $this->assertEqualsCanonicalizing($expectedIds, array_merge(...$this->searchPages(1, $query)));
    }

    /**
     * @return array<string, array{query: string, expectedIds: list<int>}>
     */
    public static function wildcardProvider(): array
    {
        return [
            'percent sign' => ['query' => '0% o', 'expectedIds' => [201]],
            'underscore'   => ['query' => 'a_b', 'expectedIds' => [203]],
            'backslash'    => ['query' => 'c\\d', 'expectedIds' => [205]],
        ];
    }

    #[Test]
    #[DataProvider('titleLengthQueryProvider')]
    public function it_accepts_a_query_as_long_as_a_title(string $query): void
    {
        $this->assertSame([[]], $this->searchPages(1, $query));
    }

    /**
     * @return array<string, array{query: string}>
     */
    public static function titleLengthQueryProvider(): array
    {
        return [
            '200 ascii characters'                => ['query' => str_repeat('x', 200)],
            '200 two-byte characters (400 bytes)' => ['query' => str_repeat('é', 200)],
            '200 percent signs'                   => ['query' => str_repeat('%', 200)],
            '200 backslashes'                     => ['query' => str_repeat('\\', 200)],
        ];
    }

    #[Test]
    public function it_rejects_a_query_longer_than_a_title(): void
    {
        $response = $this->send(
            $this->request('GET', '/api/pages', ['authenticatedAs' => 1])->withQueryParams(['filter' => ['q' => str_repeat('x', 201)]])
        );
        $body = json_decode((string) $response->getBody(), true);

        $this->assertEquals(422, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEquals('validation_error', $body['errors'][0]['code']);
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
