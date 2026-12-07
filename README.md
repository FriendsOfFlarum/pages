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

Other extensions can add an admin setting that lets the admin pick a page. The setting stores the page's id.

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

The field and the picker can also be used directly: `ext:fof/pages/admin/components/SelectPageSettingComponent` and `ext:fof/pages/admin/components/PageSelectionModal`.

### Links

- [Packagist](https://packagist.org/packages/fof/pages)
- [GitHub](https://github.com/FriendsOfFlarum/pages)
- [Sijad's Pages](https://github.com/sijad/flarum-ext-pages)

An extension by [FriendsOfFlarum](https://github.com/FriendsOfFlarum), revival commissioned by [webdeveloper.com](https://webdeveloper.com/).
