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

    /**
     * @return list<int>
     */
    protected function ids(string $body): array
    {
        return array_map(fn (array $page) => (int) $page['id'], json_decode($body, true)['data']);
    }
}
