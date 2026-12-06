import app from 'flarum/admin/app';
import Modal, { type IInternalModalAttrs } from 'flarum/common/components/Modal';
import Button from 'flarum/common/components/Button';
import InfoTile from 'flarum/common/components/InfoTile';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import classList from 'flarum/common/utils/classList';
import { throttle } from 'flarum/common/utils/throttleDebounce';
import withAttr from 'flarum/common/utils/withAttr';

import type Mithril from 'mithril';
import type Page from '../../common/models/Page';

export interface IPageSelectionModalAttrs extends IInternalModalAttrs {
  selectedPageId: string;
  onsubmit: (page: Page) => void;
}

interface PageSearchResults {
  pages: Page[];
  hasMore: boolean;
}

export default class PageSelectionModal<CustomAttrs extends IPageSelectionModalAttrs = IPageSelectionModalAttrs> extends Modal<CustomAttrs> {
  protected query = '';
  protected results = new Map<string, PageSearchResults>();
  protected pendingQueries = new Set<string>();
  protected failedQueries = new Set<string>();

  oninit(vnode: Mithril.Vnode<CustomAttrs, this>) {
    super.oninit(vnode);

    this.search();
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
    return (
      <div className="Modal-body">
        <div className="Form-group">
          <input
            type="search"
            className="FormControl PageSelectionModal-search"
            placeholder={app.translator.trans('fof-pages.admin.select_page_setting.search_placeholder', {}, true)}
            aria-label={app.translator.trans('fof-pages.admin.select_page_setting.search_placeholder', {}, true)}
            value={this.query}
            oninput={withAttr('value', (query: string) => {
              this.query = query;
              this.search();
            })}
          />
        </div>
        {this.resultsView()}
      </div>
    );
  }

  // Fixed slots: Mithril keeps the load more button's DOM node, and with it the focus, across loading and failure.
  protected resultsView(): Mithril.Children {
    const results = this.results.get(this.query);

    return [this.listView(results), this.emptyView(results), this.searchErrorView(), this.loadMoreView(results)];
  }

  protected listView(results: PageSearchResults | undefined): Mithril.Children {
    if (!results) {
      return this.failedQueries.has(this.query) ? null : <LoadingIndicator />;
    }

    if (!results.pages.length) return null;

    return <ul className="PageSelectionModal-list">{results.pages.map((page) => this.pageItem(page))}</ul>;
  }

  protected emptyView(results: PageSearchResults | undefined): Mithril.Children {
    return (
      <div role="status">
        {results?.pages.length === 0 && (
          <InfoTile icon="fas fa-search">{app.translator.trans('fof-pages.admin.select_page_setting.empty_text')}</InfoTile>
        )}
      </div>
    );
  }

  protected pageItem(page: Page): Mithril.Children {
    const selected = page.id() === this.attrs.selectedPageId;

    return (
      <li className={classList({ active: selected })} aria-current={selected ? 'true' : undefined}>
        <Button className="Button" icon={selected ? 'fas fa-check' : true} helperText={page.slug()} onclick={() => this.select(page)}>
          {page.title()}
        </Button>
      </li>
    );
  }

  protected searchErrorView(): Mithril.Children {
    if (!this.failedQueries.has(this.query) || this.pendingQueries.has(this.query)) return null;

    return (
      <InfoTile icon="fas fa-exclamation-circle" role="alert">
        {app.translator.trans('fof-pages.admin.select_page_setting.search_error')}
      </InfoTile>
    );
  }

  protected loadMoreView(results: PageSearchResults | undefined): Mithril.Children {
    const failed = this.failedQueries.has(this.query);
    const loading = this.pendingQueries.has(this.query);

    if (!failed && !results?.hasMore) return null;

    // Button's loading drops onclick but sets no disabled attribute, so the button keeps focus.
    return (
      <Button
        className="Button"
        loading={loading}
        aria-disabled={loading ? 'true' : undefined}
        aria-busy={loading ? 'true' : undefined}
        onclick={() => this.loadMore()}
      >
        {failed
          ? app.translator.trans('fof-pages.admin.select_page_setting.retry_button')
          : app.translator.trans('fof-pages.admin.select_page_setting.load_more_button')}
      </Button>
    );
  }

  protected select(page: Page): void {
    this.attrs.onsubmit(page);
    this.hide();
  }

  protected search = throttle(500, () => {
    if (this.results.has(this.query) || this.pendingQueries.has(this.query)) return;

    this.load(this.query, []);
  });

  protected loadMore(): void {
    const query = this.query;
    const loadedPages = this.results.get(query)?.pages ?? [];

    this.load(query, loadedPages).then((loaded) => {
      if (!loaded || query !== this.query) return;

      m.redraw.sync();

      const firstAppended = this.element.querySelectorAll<HTMLElement>('.PageSelectionModal-list > li > .Button')[loadedPages.length];

      if (firstAppended) {
        firstAppended.focus();
      } else if (!this.results.get(query)!.hasMore) {
        this.searchInput().focus();
      }
    });
  }

  protected load(query: string, loadedPages: Page[]): Promise<boolean> {
    const settled = () => {
      this.pendingQueries.delete(query);
      m.redraw();
    };

    this.pendingQueries.add(query);

    return app.store
      .find<Page[]>(
        'pages',
        {
          filter: { q: query },
          // Core types fields as string[], but the JSON:API server reads fields[<type>].
          fields: { pages: 'title,slug' } as unknown as string[],
          page: { offset: loadedPages.length, total: 0 },
        },
        undefined,
        // For a 500 on a debug forum, core's error modal replaces the modal stack; the modal shows the failure.
        { errorHandler: () => {} }
      )
      .then(
        (pages) => {
          this.results.set(query, { pages: [...loadedPages, ...pages], hasMore: !!pages.payload.links?.next });
          this.failedQueries.delete(query);
          settled();
          return true;
        },
        () => {
          this.failedQueries.add(query);
          settled();
          return false;
        }
      );
  }

  protected searchInput(): HTMLInputElement {
    return this.element.querySelector<HTMLInputElement>('.PageSelectionModal-search')!;
  }
}
