@php
    $page = $apiDocument->data->attributes;
    $contentHtml = $page->contentHtml;

    // Core renders this inside <noscript id="flarum-content">, which the browser ends at the first </noscript>.
    // Removing a tag can join the text around it into a new one, so repeat until none is left.
    do {
        $contentHtml = preg_replace('~</?noscript(?=[\s/>]|$)[^>]*>?~i', '', $contentHtml, -1, $count);
    } while ($count);
@endphp

<div class="container">
    <h2>{{ $page->title }}</h2>

    <div>
        {!! $contentHtml !!}
    </div>
</div>
