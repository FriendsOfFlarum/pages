import app from 'flarum/admin/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import listItems from 'flarum/common/helpers/listItems';
import classList from 'flarum/common/utils/classList';
import generateElementId from 'flarum/common/utils/generateElementId';
import PageSelectionModal from './PageSelectionModal';
import { pageFields, pageFieldset } from '../utils/pageFieldset';

import type Mithril from 'mithril';
import type RequestError from 'flarum/common/utils/RequestError';
import type Stream from 'flarum/common/utils/Stream';
import type Page from '../../common/models/Page';

export interface ISelectPageSettingComponentAttrs extends ComponentAttrs {
  label?: Mithril.Children;
  help?: Mithril.Children;
  className?: string;
  stream: Stream<string>;
  containerClassName?: string;
  disabled?: boolean;
}

type PageLookup = 'loading' | 'retrying' | 'deleted' | 'failed';

export default class SelectPageSettingComponent<
  CustomAttrs extends ISelectPageSettingComponentAttrs = ISelectPageSettingComponentAttrs,
> extends Component<CustomAttrs> {
  protected lookups = new Map<string, PageLookup>();
  // The value whose lookup outcome the status region announces.
  protected announcedPageId: string | null = null;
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
        <div id={this.labelId} className="FieldSet-label">
          {this.attrs.label}
        </div>
        {this.attrs.help && (
          <div id={this.helpTextId} className="helpText">
            {this.attrs.help}
          </div>
        )}
        <div className="SelectPageSettingComponent-current">
          <div id={this.currentPageElementId}>{this.currentPageView(value)}</div>
          <div role="status" className="visually-hidden">
            {this.announcedPageId === value && this.currentPageView(value)}
          </div>
          {this.loadingView(value)}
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

    const page = this.loadedPage(value);

    if (page) {
      return [
        page.title(),
        ' ',
        <ul className="badges">{listItems(page.badges().toArray())}</ul>,
        ' ',
        <span className="helpText">{page.slug()}</span>,
      ];
    }

    const lookup = this.lookups.get(value);

    if (lookup === 'loading' || lookup === 'retrying') return null;

    if (lookup === 'deleted') {
      return app.translator.trans('fof-pages.admin.select_page_setting.deleted_label');
    }

    return app.translator.trans('fof-pages.admin.select_page_setting.load_error');
  }

  protected loadingView(value: string): Mithril.Children {
    if (this.lookups.get(value) !== 'loading' || this.loadedPage(value)) return null;

    return <LoadingIndicator size="small" display="inline" />;
  }

  protected retryButtonView(value: string): Mithril.Children {
    const lookup = this.lookups.get(value);

    if ((lookup !== 'failed' && lookup !== 'retrying') || this.loadedPage(value)) return null;

    const retrying = lookup === 'retrying';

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
        onsubmit: (page: Page) => this.attrs.stream(page.id()!),
      },
      true
    );
  }

  protected clear(): void {
    this.attrs.stream('');
    m.redraw.sync();
    this.focusChooseButton();
  }

  protected retry(pageId: string, retryButton: HTMLButtonElement): void {
    this.lookUpPage(pageId, 'retrying').then(() => {
      if (this.lookups.get(pageId) === 'failed' || document.activeElement !== retryButton) return;

      // Choose's description reads the outcome out once it has the focus.
      this.announcedPageId = null;
      m.redraw.sync();
      this.focusChooseButton();
    });
  }

  protected focusChooseButton(): void {
    this.element.querySelector<HTMLButtonElement>('.SelectPageSettingComponent-choose')!.focus();
  }

  protected value(): string {
    // Numeric PHP setting defaults reach the stream as numbers.
    return String(this.attrs.stream() ?? '');
  }

  // A record fetched elsewhere with a sparse fieldset may lack an attribute the field renders.
  protected loadedPage(pageId: string): Page | undefined {
    const page = app.store.getById<Page>('pages', pageId);

    return page && pageFields.every((field) => page.attribute(field) !== undefined) ? page : undefined;
  }

  protected resolvePage(): void {
    const pageId = this.value();

    if (this.announcedPageId !== pageId) this.announcedPageId = null;

    if (pageId === '' || this.lookups.has(pageId) || this.loadedPage(pageId)) return;

    this.lookUpPage(pageId, 'loading');
  }

  protected lookUpPage(pageId: string, lookup: 'loading' | 'retrying'): Promise<void> {
    this.lookups.set(pageId, lookup);
    // Emptying the status region lets a renewed failure be announced again.
    this.announcedPageId = null;

    return app.store
      .find<Page>(
        'pages',
        pageId,
        { fields: pageFieldset },
        // The field shows the failure.
        { errorHandler: () => {} }
      )
      .then(
        () => {
          // Show falls back to the slug, so a bare id can resolve to another page.
          if (this.loadedPage(pageId)) {
            // The store record is the cache; once Model.delete() removes it, the next draw looks the page up.
            this.lookups.delete(pageId);
          } else {
            this.lookups.set(pageId, 'deleted');
          }
          this.announcedPageId = pageId;
          m.redraw();
        },
        (error: RequestError) => {
          this.lookups.set(pageId, error.status === 404 ? 'deleted' : 'failed');
          this.announcedPageId = pageId;
          m.redraw();
        }
      );
  }
}
