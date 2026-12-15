import app from 'flarum/admin/app';
import Modal, { type IInternalModalAttrs } from 'flarum/common/components/Modal';
import Button from 'flarum/common/components/Button';
import InfoTile from 'flarum/common/components/InfoTile';
import Input from 'flarum/common/components/Input';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import listItems from 'flarum/common/helpers/listItems';
import classList from 'flarum/common/utils/classList';
import generateElementId from 'flarum/common/utils/generateElementId';
import { debounce } from 'flarum/common/utils/throttleDebounce';
import { pageFieldset } from '../utils/pageFieldset';

import type Mithril from 'mithril';
import type ModalManagerState from 'flarum/common/states/ModalManagerState';
import type Page from '../../common/models/Page';

export interface IPageSelectionModalAttrs extends IInternalModalAttrs {
  selectedPageId: string;
  onsubmit: (page: Page) => void;
}

// Core's UserListPage debounces its search by the same delay.
const SEARCH_DELAY_MS = 250;
// The pages endpoint's default limit.
const PAGE_SIZE = 20;
// A page title's maximum length; the API rejects a longer search.
const SEARCH_MAX_LENGTH = 200;

interface PageSearch {
  pages: Page[];
  // Rows the server returned; pages drops the repeats, so it can be shorter.
  offset: number;
  hasMore: boolean;
  loading: boolean;
  // Stays set while the failed request is retried.
  failed: boolean;
}

export default class PageSelectionModal<CustomAttrs extends IPageSelectionModalAttrs = IPageSelectionModalAttrs> extends Modal<CustomAttrs> {
  protected query = '';
  protected searches = new Map<string, PageSearch>();
  protected shownQuery = '';
  protected loadAttempt = 0;
  protected scheduleSearch = debounce(SEARCH_DELAY_MS, () => this.search(this.searchQuery()));
  protected openedAs: ModalManagerState['modal'] = null;
  protected readonly badgesIdPrefix = generateElementId();
  protected readonly searchErrorId = generateElementId();

  oninit(vnode: Mithril.Vnode<CustomAttrs, this>) {
    super.oninit(vnode);

    this.openedAs = this.attrs.state.modal;
    this.search(this.searchQuery());
  }

  onremove(vnode: Mithril.VnodeDOM<CustomAttrs, this>) {
    super.onremove(vnode);

    this.scheduleSearch.cancel();
  }

  className() {
    return 'PageSelectionModal Modal--small';
  }

  title() {
    return app.translator.trans('fof-pages.admin.page_selection_modal.title');
  }

  onready() {
    this.searchInput().focus();
  }

  content() {
    const search = this.shownSearch();
    const pending = this.shownQuery !== this.searchQuery();

    return (
      <div className="Modal-body">
        <Input
          type="search"
          clearable
          ariaLabel={app.translator.trans('fof-pages.admin.page_selection_modal.search_label', {}, true)}
          placeholder={app.translator.trans('fof-pages.admin.page_selection_modal.search_placeholder', {}, true)}
          value={this.query}
          loading={pending}
          inputAttrs={{ className: 'PageSelectionModal-search', maxlength: SEARCH_MAX_LENGTH }}
          onchange={(query: string) => {
            this.query = query;
            this.scheduleSearch();

            if (this.isShowable(this.searchQuery())) this.shownQuery = this.searchQuery();

            // Input's clear button unmounts once the query is empty and would take the focus with it.
            if (!query) this.searchInput().focus();
          }}
        />
        {/* Fixed children: Mithril keeps the load more button's DOM node, and with it the focus, across loading and failure. */}
        <div className="PageSelectionModal-results">
          <div aria-busy={pending ? 'true' : undefined}>{this.listView(search)}</div>
          {this.statusView(search)}
          {this.errorView(search, pending)}
          {this.loadMoreView(search, pending)}
        </div>
      </div>
    );
  }

  protected searchQuery(): string {
    return this.query.trim();
  }

  // oninit starts the search for the initial query, and shownQuery moves only to a query with a search.
  protected shownSearch(): PageSearch {
    return this.searches.get(this.shownQuery)!;
  }

  protected isShowable(query: string): boolean {
    const search = this.searches.get(query);

    // A failed first page is retried when the query comes back; only that retry's outcome is shown.
    if (!search || (search.failed && !search.pages.length)) return false;

    return !search.loading || search.offset > 0;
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
    const badges = page.badges().toArray();
    const badgesId = `${this.badgesIdPrefix}-${page.id()}`;

    return (
      <li key={page.id()} className={classList({ active: selected })}>
        <Button
          icon={selected ? 'fas fa-check' : true}
          helperText={page.slug()}
          aria-current={selected ? 'true' : undefined}
          aria-describedby={badges.length ? badgesId : undefined}
          onclick={() => this.select(page)}
        >
          {page.title()}
        </Button>
        {badges.length > 0 && (
          <ul id={badgesId} className="badges">
            {listItems(badges)}
          </ul>
        )}
      </li>
    );
  }

  protected statusView(search: PageSearch): Mithril.Children {
    return <div role="status">{this.statusContent(search)}</div>;
  }

  // Keyed by the query, so switching to a cached search with the same count is announced again.
  protected statusContent(search: PageSearch): Mithril.Children {
    if (search.loading || search.failed) return null;

    const query = this.shownQuery;

    if (!search.pages.length) {
      return (
        <InfoTile key={query} icon="fas fa-search">
          {app.translator.trans('fof-pages.admin.page_selection_modal.empty_text')}
        </InfoTile>
      );
    }

    return (
      <span key={query} className="visually-hidden">
        {app.translator.trans('fof-pages.admin.page_selection_modal.results_text', { count: search.pages.length })}
      </span>
    );
  }

  // Keyed per attempt, so a renewed failure is announced; the wrapper keeps the key out of the results' unkeyed children.
  protected errorView(search: PageSearch, pending: boolean): Mithril.Children {
    return (
      <div>
        {search.failed && !search.loading && !pending && (
          <InfoTile key={this.loadAttempt} id={this.searchErrorId} icon="fas fa-exclamation-circle" role="alert">
            {app.translator.trans('fof-pages.admin.page_selection_modal.search_error')}
          </InfoTile>
        )}
      </div>
    );
  }

  protected loadMoreView(search: PageSearch, pending: boolean): Mithril.Children {
    if (pending || (!search.failed && !search.hasMore)) return null;

    // Not disabled while loading, so the button keeps the focus; aria-disabled tells assistive technology instead.
    return (
      <Button
        className="Button"
        loading={search.loading}
        aria-disabled={search.loading ? 'true' : undefined}
        aria-busy={search.loading ? 'true' : undefined}
        aria-describedby={search.failed && !search.loading ? this.searchErrorId : undefined}
        onclick={(event: MouseEvent) => this.loadMore(event.currentTarget as HTMLElement)}
      >
        {search.failed
          ? app.translator.trans('fof-pages.admin.page_selection_modal.retry_button')
          : app.translator.trans('fof-pages.admin.page_selection_modal.load_more_button')}
      </Button>
    );
  }

  protected select(page: Page): void {
    // The fading dialog still takes clicks after the user dismissed it.
    if (!this.isOpen()) return;

    this.attrs.onsubmit(page);
    this.hide();
  }

  protected isOpen(): boolean {
    return this.attrs.state.modal === this.openedAs && !this.element.classList.contains('out');
  }

  protected search(query: string): void {
    const search = this.searches.get(query);
    const firstPageFailed = search?.failed && !search.loading && !search.pages.length;

    if (!search || firstPageFailed) this.load(query);
  }

  protected loadMore(control: HTMLElement): void {
    const query = this.shownQuery;
    const search = this.shownSearch();

    // The click can land before the redraw that drops the button's onclick.
    if (search.loading) return;

    this.load(query).then((loaded) => {
      if (!loaded || query !== this.searchQuery() || document.activeElement !== control) return;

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
    const search = this.searches.get(query) ?? { pages: [], offset: 0, hasMore: false, loading: false, failed: false };

    this.searches.set(query, { ...search, loading: true });
    this.loadAttempt++;
    m.redraw();

    return app.store
      .find<Page[]>(
        'pages',
        {
          filter: { q: query },
          fields: pageFieldset,
          page: { offset: search.offset, limit: PAGE_SIZE, total: 0 },
        },
        undefined,
        // The picker shows the failure; core's debug error modal would replace the modal stack.
        { errorHandler: () => {} }
      )
      .then(
        (pages) => {
          // Offset paging repeats a listed page when pages were created since the last request.
          const listedIds = new Set(search.pages.map((page) => page.id()));

          this.searches.set(query, {
            pages: [...search.pages, ...pages.filter((page) => !listedIds.has(page.id()))],
            offset: search.offset + pages.length,
            hasMore: !!pages.payload.links?.next,
            loading: false,
            failed: false,
          });
          if (query === this.searchQuery()) this.shownQuery = query;
          m.redraw();

          return true;
        },
        () => {
          this.searches.set(query, { ...search, loading: false, failed: true });
          if (query === this.searchQuery()) this.shownQuery = query;
          m.redraw();

          return false;
        }
      );
  }

  protected searchInput(): HTMLInputElement {
    return this.element.querySelector<HTMLInputElement>('.PageSelectionModal-search')!;
  }
}
