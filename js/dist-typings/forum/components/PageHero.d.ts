/**
 * The `PageHero` component displays the hero on a page page.
 *
 * ### Props
 *
 * - `page`
 */
export default class PageHero extends Hero<import("flarum/forum/components/Hero").IHeroAttrs> {
    constructor();
    bodyItems(): ItemList<any>;
    /**
     * Build an item list for the contents of the page hero.
     *
     * @return {ItemList}
     */
    items(): ItemList<any>;
}
import Hero from 'flarum/forum/components/Hero';
import ItemList from 'flarum/common/utils/ItemList';
