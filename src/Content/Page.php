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
use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Contracts\View\Factory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;

class Page
{
    public function __construct(
        protected Client $api,
        protected UrlGenerator $url,
        protected SettingsRepositoryInterface $settings,
        protected Factory $view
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

        try {
            $apiDocument = $this->getApiDocument($request, $homeId);
        } catch (ModelNotFoundException) {
            return null;
        }

        // Without a visible page of that id, the lookup falls back to a page whose slug is the id.
        return $apiDocument->data->id === $homeId ? $apiDocument : null;
    }

    private function getApiDocument(ServerRequestInterface $request, string $id): object
    {
        // Core 2.0 builds the client pipe once, in the mode of its first use: the forum document, fetched without
        // error handling. Asking for that mode here makes failures throw on every core version.
        return json_decode(
            $this->api->withoutErrorHandling()->withParentRequest($request)->get('/pages/'.$id)->getBody()
        );
    }
}
