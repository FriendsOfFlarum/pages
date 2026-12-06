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

Other extensions can let an admin pick one page, or none, for a setting. The field shows the chosen page's title with a button that opens a modal to search pages by title, and a button to clear the choice. The setting stores the page id, or an empty string for none. Draft and restricted pages show their badges in the field and the modal and can still be chosen. Add `fof/pages` to the `require` section of your extension's `composer.json`, then register the setting:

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

To render the field yourself, import `ext:fof/pages/admin/components/SelectPageSettingComponent` and pass `label`, `help` and `stream` (a `Stream<string>`), and optionally `disabled` (disables both buttons), `containerClassName` (classes on the wrapper) and `className` (classes on the Choose button).

### Links

- [Packagist](https://packagist.org/packages/fof/pages)
- [GitHub](https://github.com/FriendsOfFlarum/pages)
- [Sijad's Pages](https://github.com/sijad/flarum-ext-pages)

An extension by [FriendsOfFlarum](https://github.com/FriendsOfFlarum), revival commissioned by [webdeveloper.com](https://webdeveloper.com/).
