export default class PagePage extends Page<import("flarum/common/components/Page").IPageAttrs, undefined> {
    constructor();
    oninit(vnode: any): void;
    /**
     * The page that is being viewed.
     *
     * @type {fof/pages/models/Page}
     */
    page: fof;
    view(): JSX.Element;
    /**
     * Initialize page.
     *
     * @param {fof/pages/models/Page} page
     * @protected
     */
    protected show(page: any): void;
    /**
     * Get the hero of current page.
     */
    hero(): import("mithril").Vnode<{}, {}>;
    /**
     * Get the content of page.
     */
    content(): import("mithril").Vnode<any, any>;
    /**
     * Get current page id from route.
     *
     * @return string
     */
    id(): string;
    /**
     * Load page from the store, or make a request
     * if we don't have it yet. Then initialize the page.
     */
    loadPage(): void;
}
import Page from 'flarum/common/components/Page';
