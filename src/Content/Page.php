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
use Flarum\Http\Exception\RouteNotFoundException;
use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Contracts\View\Factory;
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
            $homeId = (string) $this->settings->get('pages_home');
            $apiDocument = $homeId === '' ? null : $this->getApiDocument($request, $homeId);

            // Without a home page the actor can see, the forum home is left to the frontend instead of becoming a 404.
            if (!$apiDocument) {
                return;
            }
        } else {
            $apiDocument = $this->getApiDocument($request, $id) ?? throw new RouteNotFoundException();
        }

        $document->title = $apiDocument->data->attributes->title;

        $document->content = $this->view->make('fof-pages::content.page', compact('apiDocument'));

        $document->payload['apiDocument'] = $apiDocument;
    }

    private function getApiDocument(ServerRequestInterface $request, string $id): ?object
    {
        $response = $this->api->withParentRequest($request)->get('/pages/'.$id);

        if ($response->getStatusCode() === 404) {
            return null;
        }

        return json_decode($response->getBody());
    }
}
