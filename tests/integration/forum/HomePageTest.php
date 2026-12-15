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

use Flarum\Api\Schema;
use Flarum\Extend;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use FoF\Pages\Api\Resource\PageResource;
use FoF\Pages\Page;
use FoF\Pages\Tests\fixtures\RefusePageRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

class HomePageTest extends TestCase
{
    use RetrievesAuthorizedUsers;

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
    public function home_page_ignores_an_id_in_the_query_string(): void
    {
        $this->setting('default_route', '/pages/home');
        $this->setting('pages_home', '1');

        foreach ([['/', '2'], ['/pages/home', '2'], ['/', '99']] as [$path, $id]) {
            $response = $this->send($this->request('GET', $path)->withQueryParams(['id' => $id]));

            $this->assertEquals(200, $response->getStatusCode(), "$path?id=$id");
            $this->assertEquals(['type' => 'pages', 'id' => '1'], $this->preloadedResource($response), "$path?id=$id");
        }
    }

    /**
     * @return array<string, array{0: string|null}>
     */
    public static function unavailableHomePages(): array
    {
        return [
            'not set'          => [null],
            'empty'            => [''],
            'deleted'          => ['99'],
            'hidden to guests' => ['3'],
            'a slug'           => ['rules'],
            'an id and slug'   => ['2-rules'],
            'not a number'     => ['abc'],
        ];
    }

    #[Test]
    #[DataProvider('unavailableHomePages')]
    public function unavailable_home_page_leaves_the_forum_home_to_the_frontend(?string $pagesHome): void
    {
        $this->prepareDatabase([
            Page::class => [
                ['id' => 3, 'title' => 'Members', 'slug' => 'members', 'content' => '<t>Members only</t>', 'is_restricted' => true],
            ],
        ]);
        $this->setting('default_route', '/pages/home');
        $this->setting('pages_home', $pagesHome);

        foreach (['/', '/pages/home'] as $path) {
            $response = $this->send($this->request('GET', $path));

            $this->assertEquals(200, $response->getStatusCode(), $path);
            $this->assertEquals('Test Forum', $this->title($response), $path);
            $this->assertNull($this->preloadedResource($response), $path);
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function homePagesWithASlugNamesake(): array
    {
        return [
            'deleted'          => ['99'],
            'hidden to guests' => ['3'],
        ];
    }

    #[Test]
    #[DataProvider('homePagesWithASlugNamesake')]
    public function page_with_the_home_page_id_as_slug_is_not_looked_up(string $pagesHome): void
    {
        $this->extend(
            (new Extend\ApiResource(PageResource::class))
                ->fields(fn () => [
                    Schema\Str::make('broken')->get(fn () => throw new RuntimeException('Page include failed')),
                ])
        );
        $this->prepareDatabase([
            Page::class => [
                ['id' => 3, 'title' => 'Members', 'slug' => 'members', 'content' => '<t>Members only</t>', 'is_restricted' => true],
                ['id' => 4, 'title' => 'Three', 'slug' => '3', 'content' => '<t>Slug three</t>'],
                ['id' => 5, 'title' => 'Ninety-nine', 'slug' => '99', 'content' => '<t>Slug ninety-nine</t>'],
            ],
        ]);
        $this->setting('default_route', '/pages/home');
        $this->setting('pages_home', $pagesHome);

        foreach (['/', '/pages/home'] as $path) {
            $response = $this->send($this->request('GET', $path));

            $this->assertEquals(200, $response->getStatusCode(), $path);
            $this->assertEquals('Test Forum', $this->title($response), $path);
            $this->assertNull($this->preloadedResource($response), $path);
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function pagePaths(): array
    {
        return [...self::homePaths(), 'page route' => ['/p/1']];
    }

    #[Test]
    #[DataProvider('pagePaths')]
    public function page_api_failure_is_not_rendered_as_the_page(string $path): void
    {
        $this->extend(
            (new Extend\ApiResource(PageResource::class))
                ->fields(fn () => [
                    Schema\Str::make('broken')->get(fn () => throw new RuntimeException('Page include failed')),
                ])
        );
        $this->setting('default_route', '/pages/home');
        $this->setting('pages_home', '1');

        $response = $this->send($this->request('GET', $path));

        $this->assertEquals(500, $response->getStatusCode());
    }

    /**
     * An error document can come back instead of an exception: from a middleware, or on core 2.0 when the API
     * client was first used with error handling.
     *
     * @return array<string, array{0: int, 1: string, 2: int}>
     */
    public static function returnedErrorDocuments(): array
    {
        return [
            'not found on the forum root'      => [404, '/', 200],
            'not found on the home page route' => [404, '/pages/home', 200],
            'not found on the page route'      => [404, '/p/1', 404],
            'forbidden on the forum root'      => [403, '/', 500],
            'forbidden on the home page route' => [403, '/pages/home', 500],
            'forbidden on the page route'      => [403, '/p/1', 500],
        ];
    }

    #[Test]
    #[DataProvider('returnedErrorDocuments')]
    public function returned_error_document_is_not_rendered_as_the_page(int $apiStatus, string $path, int $expectedStatus): void
    {
        RefusePageRequests::$status = $apiStatus;
        $this->extend((new Extend\Middleware('api'))->add(RefusePageRequests::class));
        $this->setting('default_route', '/pages/home');
        $this->setting('pages_home', '1');

        $response = $this->send($this->request('GET', $path));

        $this->assertEquals($expectedStatus, $response->getStatusCode());
    }

    #[Test]
    public function restricted_home_page_is_rendered_for_members_who_may_see_it(): void
    {
        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
            ],
            Page::class => [
                ['id' => 3, 'title' => 'Members', 'slug' => 'members', 'content' => '<t>Members only</t>', 'is_restricted' => true],
            ],
            'group_permission' => [
                ['group_id' => Group::MEMBER_ID, 'permission' => 'fof-pages.viewRestricted'],
            ],
        ]);
        $this->setting('default_route', '/pages/home');
        $this->setting('pages_home', '3');

        $response = $this->send($this->request('GET', '/', ['authenticatedAs' => 2]));

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertStringContainsString('Members only', $this->noJsContent($response));
        $this->assertEquals(['type' => 'pages', 'id' => '3'], $this->preloadedResource($response));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function noscriptPages(): array
    {
        return [
            'noscript tags'             => ['<p>Before</p><noscript><img src="/pixel.gif"></noscript><p>After</p>'],
            'uppercase with attributes' => ['<p>Before</p><NOSCRIPT class="pixel"><img src="/pixel.gif"></NOSCRIPT ><p>After</p>'],
            'tab before the bracket'    => ["<p>Before</p><noscript><img src=\"/pixel.gif\"></noscript\t><p>After</p>"],
            'self-closing end tag'      => ['<p>Before</p><noscript><img src="/pixel.gif"></noscript/><p>After</p>'],
            'end tag in a comment'      => ['<p>Before</p><img src="/pixel.gif"><!-- </noscript> --><p>After</p>'],
            'end tag at the very end'   => ['<p>Before</p><img src="/pixel.gif"><p>After</p></noscript'],
            'tag split by another tag'  => ['<p>Before</p><img src="/pixel.gif"></nos<noscript>cript><p>After</p>'],
        ];
    }

    #[Test]
    #[DataProvider('noscriptPages')]
    public function html_page_stays_inside_the_no_js_content(string $html): void
    {
        $this->prepareDatabase([
            Page::class => [
                ['id' => 3, 'title' => 'Landing', 'slug' => 'landing', 'content' => '<t>'.htmlspecialchars($html).'</t>', 'is_html' => true],
            ],
        ]);
        $this->setting('default_route', '/pages/home');
        $this->setting('pages_home', '3');

        foreach (['/', '/pages/home', '/p/3'] as $path) {
            $response = $this->send($this->request('GET', $path));
            $content = $this->noJsContent($response);

            $this->assertStringContainsString('Before', $content, $path);
            $this->assertStringContainsString('<img src="/pixel.gif">', $content, $path);
            $this->assertStringContainsString('After', $content, $path);
            // The only end tag from there on must be core's own.
            $this->assertSame(1, preg_match_all('~</noscript[\s/>]~i', strstr((string) $response->getBody(), '<noscript id="flarum-content">')), $path);
        }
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
        // Ends where a browser with scripting enabled ends the element.
        preg_match('~<noscript id="flarum-content">(.*?)</noscript[\s/>]~is', (string) $response->getBody(), $matches);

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
