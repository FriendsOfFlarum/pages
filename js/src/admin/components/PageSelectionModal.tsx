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

interface PageSearch {
  pages: Page[];
  hasMore: boolean;
  loading: boolean;
  // Stays set while the failed request is retried.
  failed: boolean;
}

export default class PageSelectionModal<CustomAttrs extends IPageSelectionModalAttrs = IPageSelectionModalAttrs> extends Modal<CustomAttrs> {
  protected query = '';
  protected searches = new Map<string, PageSearch>();
  protected loadAttempt = 0;
  protected scheduleSearch = debounce(250, () => this.search(this.searchQuery()));
  protected openedAs: ModalManagerState['modal'] = null;
  protected readonly badgesIdPrefix = generateElementId();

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
    const search = this.currentSearch();

    return (
      <div className="Modal-body">
        <div className="Form-group">
          <Input
            type="search"
            clearable
            ariaLabel={app.translator.trans('fof-pages.admin.page_selection_modal.search_placeholder', {}, true)}
            placeholder={app.translator.trans('fof-pages.admin.page_selection_modal.search_placeholder', {}, true)}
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

  protected searchQuery(): string {
    return this.query.trim();
  }

  protected currentSearch(): PageSearch {
    // No entry yet: the debounced search for this query has not started.
    return this.searches.get(this.searchQuery()) ?? { pages: [], hasMore: false, loading: true, failed: false };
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
      <li className={classList({ active: selected })}>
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

    const query = this.searchQuery();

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
  protected errorView(search: PageSearch): Mithril.Children {
    return (
      <div>
        {search.failed && !search.loading && (
          <InfoTile key={this.loadAttempt} icon="fas fa-exclamation-circle" role="alert">
            {app.translator.trans('fof-pages.admin.page_selection_modal.search_error')}
          </InfoTile>
        )}
      </div>
    );
  }

  protected loadMoreView(search: PageSearch): Mithril.Children {
    if (!search.failed && !search.hasMore) return null;

    // Not disabled while loading, so the button keeps the focus; aria-disabled tells assistive technology instead.
    return (
      <Button
        className="Button"
        loading={search.loading}
        aria-disabled={search.loading ? 'true' : undefined}
        aria-busy={search.loading ? 'true' : undefined}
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
    if (this.attrs.state.modal !== this.openedAs || this.element.classList.contains('out')) return;

    this.attrs.onsubmit(page);
    this.hide();
  }

  protected search(query: string): void {
    const search = this.searches.get(query);
    const firstPageFailed = search?.failed && !search.loading && !search.pages.length;

    if (!search || firstPageFailed) this.load(query);
  }

  protected loadMore(control: HTMLElement): void {
    const query = this.searchQuery();
    const search = this.currentSearch();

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
    const search = this.searches.get(query) ?? { pages: [], hasMore: false, loading: false, failed: false };

    this.searches.set(query, { ...search, loading: true });
    this.loadAttempt++;
    m.redraw();

    return app.store
      .find<Page[]>(
        'pages',
        {
          filter: { q: query },
          fields: pageFieldset,
          page: { offset: search.pages.length, total: 0 },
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
