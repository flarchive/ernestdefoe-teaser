import app from 'flarum/forum/app';
import teaser from './teaser';

export { default as extend } from './extend';

app.initializers.add('ernestdefoe-teaser', () => {
  teaser();
});
