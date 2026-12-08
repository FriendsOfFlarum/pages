import Component, { type ComponentAttrs } from 'flarum/common/Component';
import ItemList from 'flarum/common/utils/ItemList';
import type Mithril from 'mithril';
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
export default class SelectPageSettingComponent<CustomAttrs extends ISelectPageSettingComponentAttrs = ISelectPageSettingComponentAttrs> extends Component<CustomAttrs> {
    protected lookups: Map<string, PageLookup>;
    protected lookupAttempt: number;
    protected readonly labelId: any;
    protected readonly loadErrorId: any;
    protected readonly helpTextId: any;
    oninit(vnode: Mithril.Vnode<CustomAttrs, this>): void;
    onupdate(vnode: Mithril.VnodeDOM<CustomAttrs, this>): void;
    view(): JSX.Element;
    controlItems(value: string): ItemList<Mithril.Children>;
    protected currentPageView(value: string, page: Page | undefined): Mithril.Children;
    protected pageResolving(value: string, page: Page | undefined): boolean;
    protected loadErrorView(value: string, page: Page | undefined): Mithril.Children;
    protected loadErrorMessage(lookup: PageLookup): Mithril.Children;
    protected retryButtonView(value: string, retrying: boolean): Mithril.Children;
    protected choose(value: string): void;
    protected clear(): void;
    protected retry(pageId: string, retryButton: HTMLButtonElement): void;
    protected focusControls(): void;
    protected value(): string;
    protected loadedPage(pageId: string): Page | undefined;
    protected resolvePage(): void;
    protected lookUpPage(pageId: string, lookup: 'loading' | 'retrying'): Promise<void>;
}
export {};
