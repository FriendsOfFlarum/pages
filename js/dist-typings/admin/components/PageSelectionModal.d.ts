import Modal, { type IInternalModalAttrs } from 'flarum/common/components/Modal';
import type Mithril from 'mithril';
import type ModalManagerState from 'flarum/common/states/ModalManagerState';
import type Page from '../../common/models/Page';
export interface IPageSelectionModalAttrs extends IInternalModalAttrs {
    selectedPageId: string;
    onsubmit: (page: Page) => void;
}
interface PageSearch {
    pages: Page[];
    offset: number;
    hasMore: boolean;
    loading: boolean;
    failed: boolean;
}
export default class PageSelectionModal<CustomAttrs extends IPageSelectionModalAttrs = IPageSelectionModalAttrs> extends Modal<CustomAttrs> {
    protected query: string;
    protected searches: Map<string, PageSearch>;
    protected shownQuery: string;
    protected loadAttempt: number;
    protected scheduleSearch: any;
    protected openedAs: ModalManagerState['modal'];
    protected readonly badgesIdPrefix: any;
    protected readonly searchErrorId: any;
    oninit(vnode: Mithril.Vnode<CustomAttrs, this>): void;
    onremove(vnode: Mithril.VnodeDOM<CustomAttrs, this>): void;
    className(): string;
    title(): string | any[];
    onready(): void;
    content(): JSX.Element;
    protected searchQuery(): string;
    protected shownSearch(): PageSearch;
    protected isShowable(query: string): boolean;
    protected listView(search: PageSearch): Mithril.Children;
    protected pageItem(page: Page): Mithril.Children;
    protected statusView(search: PageSearch): Mithril.Children;
    protected statusContent(search: PageSearch): Mithril.Children;
    protected errorView(search: PageSearch, pending: boolean): Mithril.Children;
    protected loadMoreView(search: PageSearch, pending: boolean): Mithril.Children;
    protected select(page: Page): void;
    protected isOpen(): boolean;
    protected search(query: string): void;
    protected loadMore(control: HTMLElement): void;
    protected load(query: string): Promise<boolean>;
    protected searchInput(): HTMLInputElement;
}
export {};
