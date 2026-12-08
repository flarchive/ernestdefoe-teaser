import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import type ExtensionPage from 'flarum/admin/components/ExtensionPage';
import GroupSelect from './components/GroupSelect';

const t = (key: string) => app.translator.trans(`ernestdefoe-teaser.admin.settings.${key}`);
const heading = (key: string, help?: string) => () => (
  <div className="PremiumTeaserAdmin-section">
    <h3>{t(key)}</h3>
    {help ? <p className="helpText">{t(help)}</p> : null}
  </div>
);

/*
 * Core's settings form gives the save button and the fields; flarum/tags
 * ships the tag picker. The defaults live in extend.php (Extend\Settings).
 * ItemList priority: higher renders first.
 */
export default [
  new Extend.Admin()
    .permission(
      () => ({
        icon: 'fas fa-crown',
        label: app.translator.trans('ernestdefoe-teaser.admin.permissions.bypass_label'),
        permission: 'teaser.bypass',
      }),
      'reply',
      90
    )
    .customSetting(heading('access_section', 'intro'), 100)
    .customSetting(function () {
      return 'flarum-tags' in app.data.extensions ? null : <p className="helpText">{t('no_tags')}</p>;
    }, 96)
    .setting(
      () =>
        'flarum-tags' in app.data.extensions
          ? {
              type: 'flarum-tags.select-tags',
              setting: 'ernestdefoe-teaser.premium_tags',
              label: t('premium_tags_label'),
              help: t('premium_tags_help'),
            }
          : null,
      95
    )
    // Groups aren't in the store when settings are registered, so the picker builds its options as it renders.
    .customSetting(function (this: ExtensionPage) {
      return (
        <GroupSelect stream={this.setting('ernestdefoe-teaser.premium_group')} label={t('premium_group_label')} help={t('premium_group_help')} />
      );
    }, 90)
    .setting(
      () => ({
        type: 'select',
        setting: 'ernestdefoe-teaser.lines',
        options: { 2: t('lines_2'), 3: t('lines_3'), 4: t('lines_4'), 5: t('lines_5') },
        default: '3',
        label: t('lines_label'),
        help: t('lines_help'),
      }),
      85
    )
    .customSetting(heading('content_section'), 80)
    .setting(() => ({ type: 'text', setting: 'ernestdefoe-teaser.heading', label: t('heading_label') }), 75)
    .setting(() => ({ type: 'textarea', setting: 'ernestdefoe-teaser.message', label: t('message_label') }), 70)
    .setting(() => ({ type: 'textarea', setting: 'ernestdefoe-teaser.bullets', label: t('bullets_label'), help: t('bullets_help') }), 65)
    .customSetting(heading('guest_section', 'guest_help'), 60)
    .setting(() => ({ type: 'text', setting: 'ernestdefoe-teaser.guest_heading', label: t('section_heading_label') }), 58)
    .setting(() => ({ type: 'textarea', setting: 'ernestdefoe-teaser.guest_message', label: t('section_message_label') }), 56)
    .setting(() => ({ type: 'text', setting: 'ernestdefoe-teaser.guest_button_text', label: t('button_text_label') }), 54)
    .setting(() => ({ type: 'text', setting: 'ernestdefoe-teaser.guest_button_url', label: t('button_url_label'), help: t('button_url_help') }), 52)
    .setting(
      () => ({ type: 'text', setting: 'ernestdefoe-teaser.guest_button2_text', label: t('button2_text_label'), help: t('button2_text_help') }),
      50
    )
    .setting(() => ({ type: 'text', setting: 'ernestdefoe-teaser.guest_button2_url', label: t('button2_url_label') }), 48)
    .customSetting(heading('member_section', 'member_help'), 45)
    .setting(() => ({ type: 'text', setting: 'ernestdefoe-teaser.member_heading', label: t('section_heading_label') }), 43)
    .setting(() => ({ type: 'textarea', setting: 'ernestdefoe-teaser.member_message', label: t('section_message_label') }), 41)
    .setting(() => ({ type: 'text', setting: 'ernestdefoe-teaser.member_button_text', label: t('button_text_label') }), 39)
    .setting(() => ({ type: 'text', setting: 'ernestdefoe-teaser.member_button_url', label: t('button_url_label'), help: t('button_url_help') }), 37)
    .setting(
      () => ({ type: 'text', setting: 'ernestdefoe-teaser.member_button2_text', label: t('button2_text_label'), help: t('button2_text_help') }),
      35
    )
    .setting(() => ({ type: 'text', setting: 'ernestdefoe-teaser.member_button2_url', label: t('button2_url_label') }), 33),
];
