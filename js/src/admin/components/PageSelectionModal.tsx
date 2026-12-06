import app from 'flarum/admin/app';
import Modal, { type IInternalModalAttrs } from 'flarum/common/components/Modal';
import Button from 'flarum/common/components/Button';
import InfoTile from 'flarum/common/components/InfoTile';
import Input from 'flarum/common/components/Input';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import listItems from 'flarum/common/helpers/listItems';
import classList from 'flarum/common/utils/classList';
import { debounce } from 'flarum/common/utils/throttleDebounce';

import type Mithril from 'mithril';
import type Page from '../../common/models/Page';

// The page attributes the picker and the page field render.
export const pageFields = ['title', 'slug', 'isHidden', 'isRestricted'];

export interface IPageSelectionModalAttrs extends IInternalModalAttrs {
  selectedPageId: string;
  onsubmit: (page: Page) => void;
}

interface PageSearch {
  pages: Page[];
  hasMore: boolean;
  loading: boolean;
  // Set by a failed request and kept while it is retried.
  failed: boolean;
}

export default class PageSelectionModal<CustomAttrs extends IPageSelectionModalAttrs = IPageSelectionModalAttrs> extends Modal<CustomAttrs> {
  protected query = '';
  protected searches = new Map<string, PageSearch>();

  oninit(vnode: Mithril.Vnode<CustomAttrs, this>) {
    super.oninit(vnode);

    this.search(this.query);
  }

  onremove(vnode: Mithril.VnodeDOM<CustomAttrs, this>) {
    super.onremove(vnode);

    this.scheduleSearch.cancel();
  }

  className() {
    return 'PageSelectionModal Modal--small';
  }

  title() {
    return app.translator.trans('fof-pages.admin.select_page_setting.modal_title');
  }

  onready() {
    this.searchInput().focus();
  }

  content() {
    const search = this.currentSearch();

    return (
      <div className="Modal-body">
        <div className="Form-group">
          <Input
            type="search"
            clearable
            ariaLabel={app.translator.trans('fof-pages.admin.select_page_setting.search_placeholder', {}, true)}
            placeholder={app.translator.trans('fof-pages.admin.select_page_setting.search_placeholder', {}, true)}
            value={this.query}
            inputAttrs={{ className: 'PageSelectionModal-search' }}
            onchange={(query: string) => {
              this.query = query;
              this.scheduleSearch();

              // Input's clear button unmounts once the query is empty and would take the focus with it.
              if (!query) this.searchInput().focus();
            }}
          />
        </div>
        {/* Fixed children: Mithril keeps the load more button's DOM node, and with it the focus, across loading and failure. */}
        <div className="PageSelectionModal-results">
          {this.listView(search)}
          {this.statusView(search)}
          {this.errorView(search)}
          {this.loadMoreView(search)}
        </div>
      </div>
    );
  }

  protected currentSearch(): PageSearch {
    // No entry yet: the debounced search for this query has not started.
    return this.searches.get(this.query) ?? { pages: [], hasMore: false, loading: true, failed: false };
  }

  protected listView(search: PageSearch): Mithril.Children {
    if (search.pages.length) {
      return <ul className="PageSelectionModal-list Dropdown-menu Dropdown-menu--inline">{search.pages.map((page) => this.pageItem(page))}</ul>;
    }

    if (search.loading && !search.failed) return <LoadingIndicator />;

    return null;
  }

  protected pageItem(page: Page): Mithril.Children {
    const selected = page.id() === this.attrs.selectedPageId;

    return (
      <li className={classList({ active: selected })} aria-current={selected ? 'true' : undefined}>
        <Button icon={selected ? 'fas fa-check' : true} helperText={page.slug()} onclick={() => this.select(page)}>
          <span className="PageSelectionModal-title">{page.title()}</span>
          {/* A <button> allows only phrasing content, so no <ul> as core uses elsewhere. */}
          <span className="badges">{listItems(page.badges().toArray(), 'span')}</span>
        </Button>
      </li>
    );
  }

  protected statusView(search: PageSearch): Mithril.Children {
    return <div role="status">{this.statusContent(search)}</div>;
  }

  protected statusContent(search: PageSearch): Mithril.Children {
    if (search.loading || search.failed) return null;

    if (!search.pages.length) {
      return <InfoTile icon="fas fa-search">{app.translator.trans('fof-pages.admin.select_page_setting.empty_text')}</InfoTile>;
    }

    return (
      <span className="visually-hidden">
        {app.translator.trans('fof-pages.admin.select_page_setting.results_text', { count: search.pages.length })}
      </span>
    );
  }

  protected errorView(search: PageSearch): Mithril.Children {
    if (!search.failed || search.loading) return null;

    return (
      <InfoTile icon="fas fa-exclamation-circle" role="alert">
        {app.translator.trans('fof-pages.admin.select_page_setting.search_error')}
      </InfoTile>
    );
  }

  protected loadMoreView(search: PageSearch): Mithril.Children {
    if (!search.failed && !search.hasMore) return null;

    // Button's loading drops onclick but sets no disabled attribute, so the button keeps focus.
    return (
      <Button
        className="Button"
        loading={search.loading}
        aria-disabled={search.loading ? 'true' : undefined}
        aria-busy={search.loading ? 'true' : undefined}
        onclick={(event: MouseEvent) => this.loadMore(event.currentTarget as HTMLElement)}
      >
        {search.failed
          ? app.translator.trans('fof-pages.admin.select_page_setting.retry_button')
          : app.translator.trans('fof-pages.admin.select_page_setting.load_more_button')}
      </Button>
    );
  }

  protected select(page: Page): void {
    this.attrs.onsubmit(page);
    this.hide();
  }

  protected scheduleSearch = debounce(250, () => this.search(this.query));

  protected search(query: string): void {
    const search = this.searches.get(query);
    const firstPageFailed = search?.failed && !search.loading && !search.pages.length;

    if (!search || firstPageFailed) this.load(query);
  }

  protected loadMore(control: HTMLElement): void {
    const query = this.query;
    const search = this.currentSearch();

    // The click can land before the redraw that drops the button's onclick.
    if (search.loading) return;

    this.load(query).then((loaded) => {
      if (!loaded || query !== this.query || document.activeElement !== control) return;

      m.redraw.sync();

      const firstAppended = this.element.querySelectorAll<HTMLElement>('.PageSelectionModal-list > li > button')[search.pages.length];

      if (firstAppended) {
        firstAppended.focus();
      } else if (!control.isConnected) {
        this.searchInput().focus();
      }
    });
  }

  protected load(query: string): Promise<boolean> {
    const search = this.searches.get(query) ?? { pages: [], hasMore: false, loading: false, failed: false };

    this.searches.set(query, { ...search, loading: true });
    m.redraw();

    return app.store
      .find<Page[]>(
        'pages',
        {
          filter: { q: query },
          // Core types fields as string[], but the JSON:API server reads fields[<type>].
          fields: { pages: pageFields.join(',') } as unknown as string[],
          page: { offset: search.pages.length, total: 0 },
        },
        undefined,
        // For a 500 on a debug forum, core's error modal replaces the modal stack; the modal shows the failure.
        { errorHandler: () => {} }
      )
      .then(
        (pages) => {
          // Offset paging repeats a listed page when pages were created since the last request.
          const listedIds = new Set(search.pages.map((page) => page.id()));

          this.searches.set(query, {
            pages: [...search.pages, ...pages.filter((page) => !listedIds.has(page.id()))],
            hasMore: !!pages.payload.links?.next,
            loading: false,
            failed: false,
          });
          m.redraw();

          return true;
        },
        () => {
          this.searches.set(query, { ...search, loading: false, failed: true });
          m.redraw();

          return false;
        }
      );
  }

  protected searchInput(): HTMLInputElement {
    return this.element.querySelector<HTMLInputElement>('.PageSelectionModal-search')!;
  }
}
