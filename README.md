# Pages by FriendsOfFlarum

![License](https://img.shields.io/badge/license-MIT-blue.svg) [![Latest Stable Version](https://img.shields.io/packagist/v/fof/pages.svg)](https://packagist.org/packages/fof/pages)

A [Flarum](https://flarum.org/) extension. Create custom static pages in Flarum. Original by @sijad.

![pages_front](https://cloud.githubusercontent.com/assets/7693001/14614939/aa14d7dc-05b8-11e6-9c24-7492820bcd1d.png)

### Installation

Use [Bazaar](https://discuss.flarum.org/d/5151-flagrow-bazaar-the-extension-marketplace) or install manually with composer:

```sh
composer require fof/pages
```

### Updating

```sh
composer update fof/pages
```

### For developers

Other extensions can let an admin pick one page, or none, for a setting. The field shows the chosen page's title with a button that opens a modal to search pages by title, and a button to clear the choice. The setting stores the page id, or an empty string for none; `0` or `false`, such as a setting default, is also read as none. Draft and restricted pages show their badges in the field and the modal and can still be chosen. Add `fof/pages` to the `require` section of your extension's `composer.json`, then register the setting:

```ts
import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';

export default [
  new Extend.Admin().setting(() => ({
    setting: 'acme-example.page_id',
    type: 'fof-pages.select-page',
    label: app.translator.trans('acme-example.admin.settings.page_label'),
  })),
];
```

If your extension works without fof/pages, list `fof/pages` in `suggest` instead of `require`, and in `extra.flarum-extension.optional-dependencies` so its JavaScript loads before yours, and register the setting only when it is enabled:

```ts
export default [
  ...('fof-pages' in flarum.extensions
    ? [
        new Extend.Admin().setting(() => ({
          setting: 'acme-example.page_id',
          type: 'fof-pages.select-page',
          label: app.translator.trans('acme-example.admin.settings.page_label'),
        })),
      ]
    : []),
];
```

To render the field yourself, import `ext:fof/pages/admin/components/SelectPageSettingComponent` and pass `label`, `help` and `stream` (a `Stream` of the page id, read as above), and optionally `disabled` (disables the buttons), `containerClassName` (classes on the wrapper) and `className` (classes on the Choose button). To add or replace controls, extend its `controlItems()`, an `ItemList` with the keys `choose` and, while a page is chosen, `clear`.

To use the picker without the field, open `ext:fof/pages/admin/components/PageSelectionModal` with `selectedPageId` (the id of the page to mark as selected, or an empty string) and `onsubmit`, which receives the chosen `Page` model before the modal closes:

```ts
app.modal.show(PageSelectionModal, { selectedPageId, onsubmit }, true);
```

The third argument `true` stacks the picker, so a modal it is opened from stays open underneath; without it the picker replaces that modal.

The chosen page may have been deleted, hidden or restricted since, so read the setting in PHP by looking the page up with the actor's visibility. `$page` is `null` when no page is chosen, or the page is gone or not visible to the actor:

```php
use FoF\Pages\Page;

$pageId = $settings->get('acme-example.page_id');
$page = $pageId ? Page::whereVisibleTo($actor)->find($pageId) : null;
```

If fof/pages is only suggested, check that it is enabled before using `FoF\Pages\Page`, with `isEnabled('fof-pages')` on the injected `Flarum\Extension\ExtensionManager`, or by registering the code through `(new Extend\Conditional())->whenExtensionEnabled('fof-pages', ...)`.

`GET /api/pages?filter[q]=…` lists the pages whose title contains the text, ignoring case on every database: MySQL and MariaDB compare in the column's collation, which by default also ignores accents; PostgreSQL and SQLite match every Unicode case variant of each character, by the Unicode data of the PHP runtime (PHP 8.3: Unicode 15.0, 8.4: 16.0, 8.5: 17.0). On PostgreSQL and SQLite a `filter[q]` longer than 200 characters matches nothing, a NUL byte or invalid UTF-8 matches nothing on every database, and MySQL and MariaDB collations also equate composed and decomposed accents while PostgreSQL and SQLite compare the characters as stored. Which pages are listed still depends on the actor's permissions.

### Links

- [Packagist](https://packagist.org/packages/fof/pages)
- [GitHub](https://github.com/FriendsOfFlarum/pages)
- [Sijad's Pages](https://github.com/sijad/flarum-ext-pages)

An extension by [FriendsOfFlarum](https://github.com/FriendsOfFlarum), revival commissioned by [webdeveloper.com](https://webdeveloper.com/).
