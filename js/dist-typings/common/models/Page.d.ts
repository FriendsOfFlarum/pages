import Model from 'flarum/common/Model';
import ItemList from 'flarum/common/utils/ItemList';
import type Mithril from 'mithril';
export default class Page extends Model {
    title(): string;
    createdAt(): Date | undefined;
    updatedAt(): Date | null | undefined;
    content(): string | undefined;
    contentHtml(): string | undefined;
    contentPlain: () => string | undefined;
    slug(): string;
    isHidden(): boolean | undefined;
    isRestricted(): boolean | undefined;
    isHtml(): boolean;
    badges(): ItemList<Mithril.Children>;
}
