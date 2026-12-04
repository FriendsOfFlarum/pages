import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import generateElementId from 'flarum/common/utils/generateElementId';
import withAttr from 'flarum/common/utils/withAttr';

import type Mithril from 'mithril';
import type { CommonFieldOptions } from 'flarum/common/components/FormGroup';
import type Stream from 'flarum/common/utils/Stream';
import type Page from '../../common/models/Page';

export interface ISelectPageSettingComponentAttrs extends CommonFieldOptions {
  settingValue: Stream<string>;
}

export default class SelectPageSettingComponent<
  CustomAttrs extends ISelectPageSettingComponentAttrs = ISelectPageSettingComponentAttrs,
> extends Component<CustomAttrs> {
  protected pages: Page[] = [];
  protected loaded = false;
  protected readonly inputId = generateElementId();
  protected readonly helpTextId = generateElementId();

  oninit(vnode: Mithril.Vnode<CustomAttrs, this>) {
    super.oninit(vnode);

    const showSelect = () => {
      this.loaded = true;
      m.redraw();
    };

    this.loadPages(0).then(showSelect, showSelect);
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
        {this.loaded ? (
          // Not core's Select: Object.keys() order puts numeric ids before the empty "none" value.
          <span className="Select">
            <select
              id={this.inputId}
              aria-describedby={this.attrs.help ? this.helpTextId : undefined}
              className="Select-input FormControl"
              value={this.attrs.settingValue()}
              onchange={withAttr('value', this.attrs.settingValue)}
            >
              <option value="">{app.translator.trans('fof-pages.admin.select_page_setting.none_label')}</option>
              {this.pages.map((page) => (
                <option value={page.id()}>{page.title()}</option>
              ))}
            </select>
            <Icon name="fas fa-sort" className="Select-caret" />
          </span>
        ) : (
          <LoadingIndicator size="small" display="inline" />
        )}
      </div>
    );
  }

  protected async loadPages(offset: number): Promise<void> {
    const pages = await app.store.find<Page[]>('pages', { page: { limit: 50, offset } });

    this.pages.push(...pages);

    if (pages.payload.links?.next) {
      await this.loadPages(offset + pages.length);
    }
  }
}
