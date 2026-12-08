import app from 'flarum/admin/app';
import addPageHomePageOption from './addPageHomePageOption';
import addPageSelectionSettingComponent from './addPageSelectionSettingComponent';

export { default as extend } from './extend';

app.initializers.add('fof-pages', () => {
  addPageHomePageOption();
  addPageSelectionSettingComponent();
});
