import { extend } from 'flarum/common/extend';
import FormGroup from 'flarum/common/components/FormGroup';
import SelectPageSettingComponent, { type ISelectPageSettingComponentAttrs } from './components/SelectPageSettingComponent';

type SettingFieldAttrs = Pick<ISelectPageSettingComponentAttrs, 'label' | 'help' | 'disabled' | 'className' | 'containerClassName'> & {
  bidi: ISelectPageSettingComponentAttrs['stream'];
};

export default function addPageSelectionSettingComponent() {
  extend(FormGroup.prototype, 'customFieldComponents', function (items) {
    items.add('fof-pages.select-page', (attrs: SettingFieldAttrs) => (
      <SelectPageSettingComponent
        label={attrs.label}
        help={attrs.help}
        stream={attrs.bidi}
        disabled={attrs.disabled}
        className={attrs.className}
        containerClassName={attrs.containerClassName}
      />
    ));
  });
}
