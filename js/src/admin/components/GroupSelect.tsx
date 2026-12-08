import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Select from 'flarum/common/components/Select';
import Group from 'flarum/common/models/Group';
import type Stream from 'flarum/common/utils/Stream';
import type Mithril from 'mithril';

export interface GroupSelectAttrs {
  stream: Stream<string>;
  label: Mithril.Children;
  help: Mithril.Children;
}

/**
 * The premium-group picker (Karl's), built as it renders: groups aren't in
 * the store yet when settings are registered. The admin payload preloads
 * every group, so nothing is fetched.
 *
 * 🚨 Options are keyed `g<id>`, not the bare id: JavaScript orders
 * integer-like object keys first, which would push "No group yet" to the
 * bottom of the list.
 */
export default class GroupSelect extends Component<GroupSelectAttrs> {
  view() {
    const { stream, label, help } = this.attrs;
    const options: Record<string, string> = { none: app.translator.trans('ernestdefoe-teaser.admin.settings.choose_group', {}, true) };

    app.store
      .all<Group>('groups')
      .filter((group) => group.id() !== Group.GUEST_ID && group.id() !== Group.MEMBER_ID)
      .forEach((group) => {
        options['g' + group.id()] = group.namePlural();
      });

    const value = stream() ? 'g' + stream() : 'none';

    return (
      <div className="Form-group">
        <label>{label}</label>
        <div className="helpText">{help}</div>
        <Select options={options} value={value in options ? value : 'none'} onchange={(key: string) => stream(key === 'none' ? '' : key.slice(1))} />
      </div>
    );
  }
}
