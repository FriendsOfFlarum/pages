import { extend } from 'flarum/common/extend';
import FormGroup from 'flarum/common/components/FormGroup';
import SelectPageSettingComponent from './components/SelectPageSettingComponent';

export default function addPageSelectionSettingComponent() {
  extend(FormGroup.prototype, 'customFieldComponents', function (items) {
    items.add('fof-pages.select-page', (attrs) => (
      <SelectPageSettingComponent
        label={attrs.label}
        help={attrs.help}
        stream={attrs.stream}
        disabled={attrs.disabled}
        className={attrs.className}
        containerClassName={attrs.containerClassName}
      />
    ));
  });
}
