import app from 'flarum/common/app';
import Model from 'flarum/common/Model';
import computed from 'flarum/common/utils/computed';
import { getPlainContent } from 'flarum/common/utils/string';
import ItemList from 'flarum/common/utils/ItemList';
import Badge from 'flarum/common/components/Badge';

import type Mithril from 'mithril';

export default class Page extends Model {
  title(): string {
    return Model.attribute<string>('title').call(this);
  }
  createdAt(): Date | undefined {
    return Model.attribute<Date | undefined, string | undefined>('createdAt', Model.transformDate).call(this);
  }
  updatedAt(): Date | null | undefined {
    return Model.attribute<Date | null | undefined, string | null | undefined>('updatedAt', Model.transformDate).call(this);
  }
  content(): string | undefined {
    return Model.attribute<string | undefined>('content').call(this);
  }
  contentHtml(): string | undefined {
    return Model.attribute<string | undefined>('contentHtml').call(this);
  }
  contentPlain = computed<string | undefined>('contentHtml', (contentHtml) =>
    typeof contentHtml === 'string' ? getPlainContent(contentHtml) : undefined
  );
  slug(): string {
    return Model.attribute<string>('slug').call(this);
  }
  isHidden(): boolean | undefined {
    return Model.attribute<boolean | undefined>('isHidden').call(this);
  }
  isRestricted(): boolean | undefined {
    return Model.attribute<boolean | undefined>('isRestricted').call(this);
  }
  isHtml(): boolean {
    return Model.attribute<boolean>('isHtml').call(this);
  }

  badges(): ItemList<Mithril.Children> {
    const items = new ItemList<Mithril.Children>();

    if (this.isHidden()) {
      items.add(
        'hidden',
        Badge.component({
          type: 'hidden',
          icon: 'fas fa-trash',
          label: app.translator.trans('fof-pages.admin.badges.hidden'),
        })
      );
    }

    if (this.isRestricted()) {
      items.add(
        'restricted',
        Badge.component({
          type: 'restricted',
          icon: 'fas fa-user-shield',
          label: app.translator.trans('fof-pages.admin.badges.restricted'),
        })
      );
    }

    return items;
  }
}
