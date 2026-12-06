import { extend } from 'flarum/common/extend';
import FormGroup, { type IFormGroupAttrs } from 'flarum/common/components/FormGroup';
import SelectPageSettingComponent from './components/SelectPageSettingComponent';

import type Stream from 'flarum/common/utils/Stream';

export default function addPageSelectionSettingComponent() {
  extend(FormGroup.prototype, 'customFieldComponents', function (items) {
    items.add('fof-pages.select-page', (attrs: IFormGroupAttrs & { bidi: Stream<string> }) => {
      // Core's patched m nulls a bidi attr on a component vnode; the field reads the same stream as `stream`.
      const { bidi, ...fieldAttrs } = attrs;

      return <SelectPageSettingComponent {...fieldAttrs} />;
    });
  });
}
