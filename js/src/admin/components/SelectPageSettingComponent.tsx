import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import classList from 'flarum/common/utils/classList';
import generateElementId from 'flarum/common/utils/generateElementId';
import PageSelectionModal from './PageSelectionModal';

import type Mithril from 'mithril';
import type { CommonFieldOptions } from 'flarum/common/components/FormGroup';
import type RequestError from 'flarum/common/utils/RequestError';
import type Stream from 'flarum/common/utils/Stream';
import type Page from '../../common/models/Page';

export interface ISelectPageSettingComponentAttrs extends CommonFieldOptions {
  settingValue: Stream<string>;
  containerClassName?: string;
  disabled?: boolean;
}

type PageLookup = 'loading' | 'retrying' | 'deleted' | 'failed';

export default class SelectPageSettingComponent<
  CustomAttrs extends ISelectPageSettingComponentAttrs = ISelectPageSettingComponentAttrs,
> extends Component<CustomAttrs> {
  protected lookups = new Map<string, PageLookup>();
  protected readonly labelId = generateElementId();
  protected readonly currentPageElementId = generateElementId();
  protected readonly helpTextId = generateElementId();

  oninit(vnode: Mithril.Vnode<CustomAttrs, this>) {
    super.oninit(vnode);

    this.resolvePage();
  }

  onbeforeupdate(vnode: Mithril.VnodeDOM<CustomAttrs, this>) {
    super.onbeforeupdate(vnode);

    this.resolvePage();
  }

  view() {
    const value = this.value();

    return (
      <div className={classList('Form-group SelectPageSettingComponent', this.attrs.containerClassName)} role="group" aria-labelledby={this.labelId}>
        <label id={this.labelId}>{this.attrs.label}</label>
        {this.attrs.help && (
          <div id={this.helpTextId} className="helpText">
            {this.attrs.help}
          </div>
        )}
        <div className="SelectPageSettingComponent-current">
          <span id={this.currentPageElementId} aria-live="polite">
            {this.currentPageView(value)}
          </span>
          {this.retryButtonView(value)}
        </div>
        <div className="Form-group Form-controls">
          <Button
            className={classList('Button SelectPageSettingComponent-choose', this.attrs.className)}
            icon="fas fa-file-alt"
            aria-describedby={this.attrs.help ? `${this.currentPageElementId} ${this.helpTextId}` : this.currentPageElementId}
            disabled={this.attrs.disabled}
            onclick={() => this.choose(value)}
          >
            {app.translator.trans('fof-pages.admin.select_page_setting.choose_button')}
          </Button>
          {value !== '' && (
            <Button className="Button Button--link" disabled={this.attrs.disabled} onclick={() => this.clear()}>
              {app.translator.trans('fof-pages.admin.select_page_setting.clear_button')}
            </Button>
          )}
        </div>
      </div>
    );
  }

  protected currentPageView(value: string): Mithril.Children {
    if (value === '') {
      return app.translator.trans('fof-pages.admin.select_page_setting.none_label');
    }

    const page = this.pageWithTitle(value);

    if (page) {
      return page.title() as string;
    }

    if (this.lookups.get(value) === 'deleted') {
      return app.translator.trans('fof-pages.admin.select_page_setting.deleted_label');
    }

    if (this.lookups.get(value) === 'failed') {
      return app.translator.trans('fof-pages.admin.select_page_setting.load_error');
    }

    // The Retry button shows the spinner; the emptied text lets a renewed failure be announced again.
    if (this.lookups.get(value) === 'retrying') return null;

    return <LoadingIndicator size="small" display="inline" />;
  }

  protected retryButtonView(value: string): Mithril.Children {
    const lookup = this.lookups.get(value);

    if ((lookup !== 'failed' && lookup !== 'retrying') || this.pageWithTitle(value)) return null;

    const retrying = lookup === 'retrying';

    // Button's loading drops onclick but sets no disabled attribute, so the button keeps focus.
    return (
      <Button
        className="Button Button--link"
        loading={retrying}
        aria-describedby={this.currentPageElementId}
        aria-disabled={retrying ? 'true' : undefined}
        aria-busy={retrying ? 'true' : undefined}
        disabled={this.attrs.disabled}
        onclick={(event: MouseEvent) => this.retry(value, event.currentTarget as HTMLButtonElement)}
      >
        {app.translator.trans('fof-pages.admin.select_page_setting.retry_button')}
      </Button>
    );
  }

  protected choose(value: string): void {
    // Stacked: the field may itself sit in a settings modal.
    app.modal.show(
      PageSelectionModal,
      {
        selectedPageId: value,
        onsubmit: (page: Page) => this.attrs.settingValue(page.id()!),
      },
      true
    );
  }

  protected clear(): void {
    this.attrs.settingValue('');
    m.redraw.sync();
    this.focusChooseButton();
  }

  protected retry(pageId: string, retryButton: HTMLButtonElement): void {
    this.lookUpPage(pageId, 'retrying').then(() => {
      if (this.lookups.get(pageId) === 'failed' || document.activeElement !== retryButton) return;

      m.redraw.sync();
      this.focusChooseButton();
    });
  }

  protected focusChooseButton(): void {
    this.element.querySelector<HTMLButtonElement>('.SelectPageSettingComponent-choose')!.focus();
  }

  protected value(): string {
    // Numeric PHP setting defaults reach the stream as numbers.
    return String(this.attrs.settingValue() ?? '');
  }

  // A record fetched elsewhere with a sparse fieldset may lack the title.
  protected pageWithTitle(pageId: string): Page | undefined {
    const page = app.store.getById<Page>('pages', pageId);

    return page?.title() === undefined ? undefined : page;
  }

  protected resolvePage(): void {
    const pageId = this.value();

    if (pageId === '' || this.lookups.has(pageId) || this.pageWithTitle(pageId)) return;

    this.lookUpPage(pageId, 'loading');
  }

  protected lookUpPage(pageId: string, lookup: 'loading' | 'retrying'): Promise<void> {
    this.lookups.set(pageId, lookup);

    return app.store
      .find<Page>(
        'pages',
        pageId,
        // Core types fields as string[], but the JSON:API server reads fields[<type>].
        { fields: { pages: 'title' } as unknown as string[] },
        // For a 500 on a debug forum, core's error modal replaces the modal stack; the field shows the failure.
        { errorHandler: () => {} }
      )
      .then(
        () => {
          // Show falls back to the slug, so a bare id can resolve to another page.
          if (this.pageWithTitle(pageId)) {
            // The store record is the cache; once Model.delete() removes it, the next draw looks the page up.
            this.lookups.delete(pageId);
          } else {
            this.lookups.set(pageId, 'deleted');
          }
          m.redraw();
        },
        (error: RequestError) => {
          this.lookups.set(pageId, error.status === 404 ? 'deleted' : 'failed');
          m.redraw();
        }
      );
  }
}
