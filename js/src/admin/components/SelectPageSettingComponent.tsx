import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import generateElementId from 'flarum/common/utils/generateElementId';
import withAttr from 'flarum/common/utils/withAttr';

import type Mithril from 'mithril';
import type { CommonFieldOptions } from 'flarum/common/components/FormGroup';
import type { ApiResponsePlural } from 'flarum/common/Store';
import type Stream from 'flarum/common/utils/Stream';
import type Page from '../../common/models/Page';

export interface ISelectPageSettingComponentAttrs extends CommonFieldOptions {
  settingValue: Stream<string>;
  disabled?: boolean;
}

export default class SelectPageSettingComponent<
  CustomAttrs extends ISelectPageSettingComponentAttrs = ISelectPageSettingComponentAttrs,
> extends Component<CustomAttrs> {
  protected pages: Page[] = [];
  protected loaded = false;
  protected loadFailed = false;
  protected readonly inputId = generateElementId();
  protected readonly helpTextId = generateElementId();

  oninit(vnode: Mithril.Vnode<CustomAttrs, this>) {
    super.oninit(vnode);

    this.loadPages(0).then(() => {
      if (this.loadFailed) return;

      this.loaded = true;
      m.redraw();
    });
  }

  view() {
    return (
      <div className="Form-group SelectPageSettingComponent">
        <label for={this.inputId}>{this.attrs.label}</label>
        {this.attrs.help && (
          <div id={this.helpTextId} className="helpText">
            {this.attrs.help}
          </div>
        )}
        {this.fieldView()}
      </div>
    );
  }

  protected fieldView(): Mithril.Children {
    if (this.loadFailed) {
      return <p className="SelectPageSettingComponent-error">{app.translator.trans('fof-pages.admin.select_page_setting.load_error')}</p>;
    }

    if (!this.loaded) {
      return <LoadingIndicator size="small" display="inline" />;
    }

    // Numeric PHP setting defaults reach the stream as numbers.
    const value = String(this.attrs.settingValue() ?? '');
    const isDeletedPage = value !== '' && !this.pages.some((page) => page.id() === value);

    // Not core's Select: Object.keys() order puts numeric ids before the empty "none" value.
    return (
      <span className="Select">
        <select
          id={this.inputId}
          aria-describedby={this.attrs.help ? this.helpTextId : undefined}
          className="Select-input FormControl"
          value={value}
          onchange={withAttr('value', this.attrs.settingValue)}
          disabled={this.attrs.disabled}
        >
          <option value="">{app.translator.trans('fof-pages.admin.select_page_setting.none_label')}</option>
          {isDeletedPage && <option value={value}>{app.translator.trans('fof-pages.admin.select_page_setting.deleted_label')}</option>}
          {this.pages.map((page) => (
            <option value={page.id()}>{page.title()}</option>
          ))}
        </select>
        <Icon name="fas fa-sort" className="Select-caret" />
      </span>
    );
  }

  protected async loadPages(offset: number): Promise<void> {
    let pages: ApiResponsePlural<Page>;

    try {
      pages = await app.store.find<Page[]>('pages', {
        // Core types fields as string[], but the JSON:API server reads fields[<type>].
        fields: { pages: 'title' } as unknown as string[],
        page: { limit: 50, offset },
      });
    } catch {
      this.loadFailed = true;
      m.redraw();
      return;
    }

    this.pages.push(...pages);

    if (pages.payload.links?.next) {
      await this.loadPages(offset + pages.length);
    }
  }
}
