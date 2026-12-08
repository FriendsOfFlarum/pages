/**
 * The `EditPageModal` component shows a modal dialog which allows the user
 * to create or edit a page.
 */
export default class EditPageModal extends FormModal<import("flarum/common/components/FormModal").IFormModalAttrs, undefined> {
    constructor();
    oninit(vnode: any): void;
    page: any;
    pageTitle: Stream<any> | undefined;
    slug: Stream<any> | undefined;
    pageContent: Stream<any> | undefined;
    isHidden: Stream<any> | undefined;
    isRestricted: Stream<any> | undefined;
    isHtml: Stream<any> | undefined;
    title(): any;
    content(): JSX.Element;
    onsubmit(e: any): void;
    hideAndRefresh(): void;
    delete(): void;
}
import FormModal from 'flarum/common/components/FormModal';
import Stream from 'flarum/common/utils/Stream';
