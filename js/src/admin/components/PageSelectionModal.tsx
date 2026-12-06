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
    this.element.querySelector<HTMLInputElement>('.PageSelectionModal-search')!.focus();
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

  protected resultsView(): Mithril.Children {
    const results = this.results.get(this.query);

    if (!results) {
      return this.pendingQueries.has(this.query) ? <LoadingIndicator /> : null;
    }

    if (!results.pages.length) {
      return <InfoTile icon="fas fa-search">{app.translator.trans('fof-pages.admin.select_page_setting.empty_text')}</InfoTile>;
    }

    return [
      <ul className="PageSelectionModal-list Dropdown-menu Dropdown-menu--inline">{results.pages.map((page) => this.pageItem(page))}</ul>,
      this.loadMoreView(results),
    ];
  }

  protected pageItem(page: Page): Mithril.Children {
    const selected = page.id() === this.attrs.selectedPageId;

    return (
      <li className={classList({ active: selected })} aria-current={selected ? 'true' : undefined}>
        <Button icon={selected ? 'fas fa-check' : true} helperText={page.slug()} onclick={() => this.select(page)}>
          {page.title()}
        </Button>
      </li>
    );
  }

  protected loadMoreView(results: PageSearchResults): Mithril.Children {
    if (this.pendingQueries.has(this.query)) {
      return <LoadingIndicator />;
    }

    if (!results.hasMore) {
      return null;
    }

    return (
      <Button className="Button Button--block" onclick={() => this.load(this.query, results.pages)}>
        {app.translator.trans('fof-pages.admin.select_page_setting.load_more_button')}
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

  protected load(query: string, loadedPages: Page[]): void {
    const settled = () => {
      this.pendingQueries.delete(query);
      m.redraw();
    };

    this.pendingQueries.add(query);

    app.store
      .find<Page[]>('pages', {
        filter: { q: query },
        // Core types fields as string[], but the JSON:API server reads fields[<type>].
        fields: { pages: 'title,slug' } as unknown as string[],
        page: { offset: loadedPages.length, total: 0 },
      })
      .then((pages) => {
        this.results.set(query, { pages: [...loadedPages, ...pages], hasMore: !!pages.payload.links?.next });
        settled();
      }, settled);
  }
}
