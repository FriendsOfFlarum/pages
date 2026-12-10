<?php

/*
 * This file is part of fof/pages.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Pages\Tests\integration\forum;

use Flarum\Testing\integration\TestCase;
use FoF\Pages\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

class HomePageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-pages');

        $this->setting('forum_title', 'Test Forum');

        $this->prepareDatabase([
            Page::class => [
                ['id' => 1, 'title' => 'About', 'slug' => 'about', 'content' => '<t>About this forum</t>'],
                ['id' => 2, 'title' => 'Rules', 'slug' => 'rules', 'content' => '<t>Forum rules</t>'],
            ],
        ]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function homePaths(): array
    {
        return [
            'forum root'      => ['/'],
            'home page route' => ['/pages/home'],
        ];
    }

    #[Test]
    #[DataProvider('homePaths')]
    public function home_page_is_rendered_and_preloaded(string $path): void
    {
        $this->setting('default_route', '/pages/home');
        $this->setting('pages_home', '1');

        $response = $this->send($this->request('GET', $path));

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertStringContainsString('About this forum', $this->noJsContent($response));
        $this->assertEquals(['type' => 'pages', 'id' => '1'], $this->preloadedResource($response));
    }

    #[Test]
    public function home_page_route_has_the_page_title(): void
    {
        $this->setting('pages_home', '1');

        $response = $this->send($this->request('GET', '/pages/home'));

        $this->assertEquals('About - Test Forum', $this->title($response));
    }

    #[Test]
    public function page_route_is_unchanged(): void
    {
        $this->setting('pages_home', '1');

        $response = $this->send($this->request('GET', '/p/2-rules'));

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals('Rules - Test Forum', $this->title($response));
        $this->assertStringContainsString('Forum rules', $this->noJsContent($response));
        $this->assertEquals(['type' => 'pages', 'id' => '2'], $this->preloadedResource($response));
    }

    #[Test]
    public function missing_page_route_is_not_found(): void
    {
        $response = $this->send($this->request('GET', '/p/99'));

        $this->assertEquals(404, $response->getStatusCode());
    }

    protected function title(ResponseInterface $response): string
    {
        preg_match('~<title>(.*?)</title>~s', (string) $response->getBody(), $matches);

        return html_entity_decode($matches[1]);
    }

    protected function noJsContent(ResponseInterface $response): string
    {
        preg_match('~<noscript id="flarum-content">(.*?)</noscript>~s', (string) $response->getBody(), $matches);

        return $matches[1];
    }

    /**
     * @return array{type: string, id: string}|null
     */
    protected function preloadedResource(ResponseInterface $response): ?array
    {
        preg_match('~<script id="flarum-json-payload" type="application/json">(.*?)</script>~s', (string) $response->getBody(), $matches);

        $data = json_decode($matches[1], true)['apiDocument']['data'] ?? null;

        return $data ? ['type' => $data['type'], 'id' => $data['id']] : null;
    }
}
