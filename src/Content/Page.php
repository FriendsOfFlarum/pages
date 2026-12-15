<?php

/*
 * This file is part of fof/pages.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Pages\Content;

use Flarum\Api\Client;
use Flarum\Frontend\Document;
use Flarum\Http\RequestUtil;
use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;
use FoF\Pages\PageRepository;
use Illuminate\Contracts\View\Factory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

class Page
{
    public function __construct(
        protected Client $api,
        protected UrlGenerator $url,
        protected SettingsRepositoryInterface $settings,
        protected Factory $view,
        protected PageRepository $pages
    ) {
    }

    public function __invoke(Document $document, ServerRequestInterface $request): void
    {
        // Route parameters only: a query string `?id=` must not pick the page shown on the home route.
        $id = Arr::get($request->getAttribute('routeParameters', []), 'id');

        if ($id === null) {
            $apiDocument = $this->getHomeApiDocument($request);

            // Without a home page the actor can see, the forum home is left to the frontend instead of becoming a 404.
            if (!$apiDocument) {
                return;
            }
        } else {
            $apiDocument = $this->getApiDocument($request, $id);
        }

        $document->title = $apiDocument->data->attributes->title;

        $document->content = $this->view->make('fof-pages::content.page', compact('apiDocument'));

        $document->payload['apiDocument'] = $apiDocument;
    }

    private function getHomeApiDocument(ServerRequestInterface $request): ?object
    {
        $homeId = (string) $this->settings->get('pages_home');

        if ($homeId === '') {
            return null;
        }

        // Without a visible page of that id, the API lookup would fall back to a page whose slug is the id.
        if (!$this->pages->query()->whereVisibleTo(RequestUtil::getActor($request))->whereKey($homeId)->exists()) {
            return null;
        }

        try {
            return $this->getApiDocument($request, $homeId);
        } catch (ModelNotFoundException) {
            return null;
        }
    }

    private function getApiDocument(ServerRequestInterface $request, string $id): object
    {
        // Failures should reach the forum's error handling as the original exception. An error document can still
        // come back: core 2.0 fixes the mode at the client's first use in the request, and a middleware may refuse
        // with a response.
        $response = $this->api->withoutErrorHandling()->withParentRequest($request)->get('/pages/'.$id);
        $status = $response->getStatusCode();

        if ($status === 404) {
            throw new ModelNotFoundException();
        }

        if ($status >= 400) {
            throw new RuntimeException("The API answered the request for page $id with $status.");
        }

        return json_decode($response->getBody());
    }
}
