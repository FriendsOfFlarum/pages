import app from 'flarum/admin/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Tooltip from 'flarum/common/components/Tooltip';
import listItems from 'flarum/common/helpers/listItems';
import classList from 'flarum/common/utils/classList';
import generateElementId from 'flarum/common/utils/generateElementId';
import ItemList from 'flarum/common/utils/ItemList';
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
  stream: Stream<string | number>;
  containerClassName?: string;
  disabled?: boolean;
}

type PageLookup = 'loading' | 'retrying' | 'deleted' | 'failed';

export default class SelectPageSettingComponent<
  CustomAttrs extends ISelectPageSettingComponentAttrs = ISelectPageSettingComponentAttrs,
> extends Component<CustomAttrs> {
  protected lookups = new Map<string, PageLookup>();
  protected lookupAttempt = 0;
  protected readonly labelId = generateElementId();
  protected readonly loadErrorId = generateElementId();
  protected readonly helpTextId = generateElementId();

  oninit(vnode: Mithril.Vnode<CustomAttrs, this>) {
    super.oninit(vnode);

    this.resolvePage();
  }

  onupdate(vnode: Mithril.VnodeDOM<CustomAttrs, this>) {
    super.onupdate(vnode);

    this.resolvePage();
  }

  view() {
    const value = this.value();
    const page = value === '' ? undefined : this.loadedPage(value);
    const label = this.attrs.label;

    return (
      <div
        className={classList('Form-group SelectPageSettingComponent', this.attrs.containerClassName)}
        role={label ? 'group' : undefined}
        aria-labelledby={label ? this.labelId : undefined}
      >
        {label && (
          <div id={this.labelId} className="FieldSet-label">
            {label}
          </div>
        )}
        {this.attrs.help && (
          <div id={this.helpTextId} className="helpText">
            {this.attrs.help}
          </div>
        )}
        <div className="ButtonGroup SelectPageSettingComponent-controls">{this.controlItems(value).toArray()}</div>
        {this.loadErrorView(value, page)}
      </div>
    );
  }

  controlItems(value: string): ItemList<Mithril.Children> {
    const items = new ItemList<Mithril.Children>();
    const page = value === '' ? undefined : this.loadedPage(value);
    const failed = !page && this.lookups.get(value) === 'failed';
    const describedBy = [this.attrs.help ? this.helpTextId : '', failed ? this.loadErrorId : ''].filter(Boolean).join(' ');

    items.add(
      'choose',
      <Button
        className={classList('Button SelectPageSettingComponent-choose', this.attrs.className)}
        icon="fas fa-file-alt"
        aria-label={this.pageResolving(value, page) ? app.translator.trans('core.lib.loading_indicator.accessible_label') : undefined}
        aria-describedby={describedBy || undefined}
        disabled={this.attrs.disabled}
        onclick={() => this.choose(value)}
      >
        {this.currentPageView(value, page)}
      </Button>,
      100
    );

    if (value !== '') {
      items.add(
        'clear',
        <Tooltip text={app.translator.trans('fof-pages.admin.select_page_setting.clear_button')}>
          <Button
            className="Button Button--icon"
            icon="fas fa-times"
            aria-label={app.translator.trans('fof-pages.admin.select_page_setting.clear_button')}
            aria-describedby={this.attrs.help ? this.helpTextId : undefined}
            disabled={this.attrs.disabled}
            onclick={() => this.clear()}
          />
        </Tooltip>,
        90
      );
    }

    return items;
  }

  protected currentPageView(value: string, page: Page | undefined): Mithril.Children {
    if (value === '') {
      return app.translator.trans('fof-pages.admin.select_page_setting.choose_button');
    }

    if (page) {
      return (
        <>
          {page.title()} <ul className="badges">{listItems(page.badges().toArray())}</ul> <span className="helpText">{page.slug()}</span>
        </>
      );
    }

    if (this.pageResolving(value, page)) {
      return <LoadingIndicator size="small" display="inline" />;
    }

    if (this.lookups.get(value) === 'deleted') {
      return app.translator.trans('fof-pages.admin.select_page_setting.deleted_label');
    }

    return app.translator.trans('fof-pages.admin.select_page_setting.unloaded_label', { id: value });
  }

  protected pageResolving(value: string, page: Page | undefined): boolean {
    const lookup = this.lookups.get(value);

    // No lookup yet: onupdate starts it after this draw.
    return value !== '' && !page && (lookup === undefined || lookup === 'loading');
  }

  // Outside the button: a button's content is presentational, so an alert inside it is never announced.
  protected loadErrorView(value: string, page: Page | undefined): Mithril.Children {
    const lookup = this.lookups.get(value);

    if (page || (lookup !== 'failed' && lookup !== 'retrying')) return null;

    return (
      <div className="SelectPageSettingComponent-loadError">
        <span id={this.loadErrorId}>{this.loadErrorMessage(lookup)}</span>
        {this.retryButtonView(value, lookup === 'retrying')}
      </div>
    );
  }

  protected loadErrorMessage(lookup: PageLookup): Mithril.Children {
    if (lookup !== 'failed') return null;

    // A new node per attempt, so a renewed failure is announced again.
    return (
      <span key={this.lookupAttempt} role="alert">
        {app.translator.trans('fof-pages.admin.select_page_setting.load_error')}
      </span>
    );
  }

  protected retryButtonView(value: string, retrying: boolean): Mithril.Children {
    return (
      <Button
        className="Button Button--link"
        loading={retrying}
        aria-describedby={retrying ? undefined : this.loadErrorId}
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
    this.focusControls();
  }

  protected retry(pageId: string, retryButton: HTMLButtonElement): void {
    // The button stays enabled while retrying, so it keeps the focus.
    if (this.lookups.get(pageId) === 'retrying') return;

    this.lookUpPage(pageId, 'retrying').then(() => {
      if (this.lookups.get(pageId) === 'failed' || document.activeElement !== retryButton) return;

      this.focusControls();
    });
  }

  protected focusControls(): void {
    // Draw first, so focus lands on the updated button.
    m.redraw.sync();

    const controls = this.element.querySelector('.SelectPageSettingComponent-controls')!;
    // controlItems() may have replaced Choose.
    const control =
      controls.querySelector<HTMLButtonElement>('.SelectPageSettingComponent-choose') ??
      controls.querySelector<HTMLButtonElement>('button:not(:disabled)');

    control?.focus();
  }

  protected value(): string {
    const stored = this.attrs.stream();

    // Page ids start at 1, so a numeric default of 0 means none as well.
    return stored && String(stored) !== '0' ? String(stored) : '';
  }

  // A record fetched elsewhere with a sparse fieldset may lack an attribute the field renders.
  protected loadedPage(pageId: string): Page | undefined {
    const page = app.store.getById<Page>('pages', pageId);

    return page && pageFields.every((field) => page.attribute(field) !== undefined) ? page : undefined;
  }

  protected resolvePage(): void {
    const pageId = this.value();

    if (pageId === '' || this.lookups.has(pageId) || this.loadedPage(pageId)) return;

    this.lookUpPage(pageId, 'loading');
  }

  protected lookUpPage(pageId: string, lookup: 'loading' | 'retrying'): Promise<void> {
    this.lookups.set(pageId, lookup);
    this.lookupAttempt++;

    return app.store.find<Page>('pages', pageId, { fields: pageFieldset }, { errorHandler: () => {} }).then(
      () => {
        // Show falls back to the slug, so a bare id can resolve to another page.
        if (this.loadedPage(pageId)) {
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
