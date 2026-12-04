import { extend } from 'flarum/common/extend';
import FormGroup, { type IFormGroupAttrs } from 'flarum/common/components/FormGroup';
import SelectPageSettingComponent from './components/SelectPageSettingComponent';

import type Stream from 'flarum/common/utils/Stream';

export default function addPageSelectionSettingComponent() {
  extend(FormGroup.prototype, 'customFieldComponents', function (items) {
    items.add('fof-pages.select-page', (attrs: IFormGroupAttrs & { bidi: Stream<string> }) => {
      const { bidi, ...fieldAttrs } = attrs;

      return <SelectPageSettingComponent {...fieldAttrs} settingValue={bidi} />;
    });
  });
}
