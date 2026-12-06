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
use FoF\Pages\Search\CaseInsensitivePattern;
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
            27 => 'Regex a(b|c)$',
            28 => 'Tab',
            29 => 'Twice x{2}',
            30 => 'Boxx',
            31 => 'Sum a+b',
            32 => 'Range a-b',
            33 => 'Range ab',
            34 => str_pad('Long title', 200, '.'),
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
            'empty query lists every page to the admin'        => ['authenticatedAs' => 1, 'query' => '', 'expectedIds' => [...range(1, 34), 101, 102]],
            'empty query lists only visible pages to a member' => ['authenticatedAs' => 2, 'query' => '', 'expectedIds' => range(1, 34)],
            'empty query lists only visible pages to a guest'  => ['authenticatedAs' => null, 'query' => '', 'expectedIds' => range(1, 34)],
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
    #[DataProvider('literalQueryProvider')]
    public function it_matches_the_query_literally_and_in_any_case(string $query, array $expectedIds): void
    {
        $this->assertEqualsCanonicalizing($expectedIds, array_merge(...$this->searchPages(1, $query)));
    }

    /**
     * Every query asserts only what all drivers match: MySQL's utf8mb4_unicode_ci also ignores accents
     * and equates `ß` with `ss`, so decoys differ from the match by more than that. Characters MySQL's
     * collation folds differently (`ẞ`, `İ`) are covered by CaseInsensitivePatternTest.
     *
     * @return array<string, array{query: string, expectedIds: list<int>}>
     */
    public static function literalQueryProvider(): array
    {
        return [
            'percent is literal'                         => ['query' => '50%', 'expectedIds' => [3]],
            'underscore is literal'                      => ['query' => 'e_c', 'expectedIds' => [5]],
            'backslash is literal'                       => ['query' => ':\\U', 'expectedIds' => [7]],
            'asterisk is literal'                        => ['query' => 'C*', 'expectedIds' => [9]],
            'question mark is literal'                   => ['query' => 'y?', 'expectedIds' => [11]],
            'brackets are literal'                       => ['query' => '[draft]', 'expectedIds' => [13]],
            'caret is literal'                           => ['query' => '^2', 'expectedIds' => [16]],
            'dot is literal'                             => ['query' => '1.5', 'expectedIds' => [19]],
            'parentheses, bar and dollar are literal'    => ['query' => 'a(b|c)$', 'expectedIds' => [27]],
            'braces are literal'                         => ['query' => 'x{2}', 'expectedIds' => [29]],
            'plus is literal'                            => ['query' => 'a+b', 'expectedIds' => [31]],
            'hyphen is literal'                          => ['query' => 'a-b', 'expectedIds' => [32]],
            'lowercase accented query matches uppercase' => ['query' => 'école', 'expectedIds' => [21]],
            'lowercase umlaut query matches uppercase'   => ['query' => 'ärger', 'expectedIds' => [23]],
            'uppercase umlaut query matches mixed case'  => ['query' => 'ÄRGER', 'expectedIds' => [23]],
            'capital sigma matches final sigma'          => ['query' => 'ΟΔΥΣΣΕΥΣ', 'expectedIds' => [24]],
            'final sigma matches capital sigma'          => ['query' => 'σας', 'expectedIds' => [26]],
            'a query as long as a title matches it'      => ['query' => str_pad('Long title', 200, '.'), 'expectedIds' => [34]],
            'a query longer than any title matches none' => ['query' => str_pad('Long title', 201, '.'), 'expectedIds' => []],
            'invalid utf-8 matches nothing'              => ['query' => "Why\xFF", 'expectedIds' => []],
            'a nul byte matches nothing'                 => ['query' => "Why\0", 'expectedIds' => []],
            'an overlong query matches nothing'          => ['query' => str_repeat('é', 30000), 'expectedIds' => []],
        ];
    }

    /**
     * Under the "C" collation PostgreSQL folds only ASCII case, so a match here cannot come from the
     * database's ctype.
     */
    #[Test]
    public function the_postgresql_pattern_matches_any_case_under_the_c_collation(): void
    {
        if ($this->database()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL only.');
        }

        $matches = fn (string $title, string $pattern): bool => $this->database()->selectOne(
            'select (cast(? as text) collate "C") ~ ? as matches',
            [$title, $pattern]
        )->matches;

        $this->assertFalse($matches('École des fans', '(?i)école'), 'expected the C collation to fold only ASCII case');

        $rows = [
            ['école', 'École des fans', true],
            ['ÉCOLE', 'école', true],
            ['ärger', 'Ärger im Forum', true],
            ['ΟΔΥΣΣΕΥΣ', 'Οδυσσευς', true],
            ['ΟΔΥΣΣΕΥΣ', 'Οδυσσεια', false],
        ];

        foreach ($rows as [$query, $title, $expected]) {
            $this->assertSame($expected, $matches($title, CaseInsensitivePattern::posixRegex($query)), "$query in $title");
        }
    }

    /**
     * "xaQb" catches a wildcard, "xab" a quantifier or alternation, the matching title an anchor or
     * escape; a syntax error throws.
     */
    #[Test]
    public function every_ascii_punctuation_character_is_literal_in_the_postgresql_pattern(): void
    {
        if ($this->database()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL only.');
        }

        $matches = fn (string $title, string $pattern): bool => $this->database()->selectOne(
            'select cast(? as text) ~ cast(? as text) as matches',
            [$title, $pattern]
        )->matches;

        foreach (str_split('!"#$%&\'()*+,-./:;<=>?@[\]^_`{|}~') as $character) {
            $pattern = CaseInsensitivePattern::posixRegex("a{$character}b");

            $this->assertTrue($matches("xa{$character}by", $pattern), "a{$character}b in xa{$character}by");
            $this->assertFalse($matches('xaQb', $pattern), "a{$character}b in xaQb");
            $this->assertFalse($matches('xab', $pattern), "a{$character}b in xab");
        }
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
