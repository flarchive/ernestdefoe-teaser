import app from 'flarum/forum/app';
import { extend, override } from 'flarum/common/extend';
import CommentPost from 'flarum/forum/components/CommentPost';
import DiscussionPage from 'flarum/forum/components/DiscussionPage';
import DiscussionControls from 'flarum/forum/utils/DiscussionControls';
import type Discussion from 'flarum/common/models/Discussion';
import type ItemList from 'flarum/common/utils/ItemList';
import type Mithril from 'mithril';
import TeaserBox from './components/TeaserBox';
import { watchLines } from './clamp';

const teased = (discussion?: Discussion | false | null): boolean => !!discussion && !!discussion.attribute('premiumTeaser');

/**
 * A premium discussion, seen from outside. The server already sent only the
 * opening lines of the first post and no replies (and refuses a reply); this
 * fades the lines into the box and takes away the ways to try replying.
 */
export default function teaser() {
  const lines = (): number => app.forum.attribute<{ lines?: number }>('premiumTeaser')?.lines || 3;

  extend(CommentPost.prototype, 'classes', function (this: CommentPost, classes: string[]) {
    const post = this.attrs.post;
    if (post.number() === 1 && teased(post.discussion())) {
      classes.push('PremiumTeaserPost', `PremiumTeaserPost--${lines()}`);
    }
  });

  // The opening lines go in one wrapper inside the post body, so the cut and
  // the fade apply to them alone: not to the body's padding or background (a
  // theme's card), nor to what other extensions add at the top of the body.
  extend(CommentPost.prototype, 'content', function (this: CommentPost, content: Mithril.Children[]) {
    const post = this.attrs.post;
    if (post.number() !== 1 || !teased(post.discussion())) return;
    for (const child of content as Mithril.Vnode<any>[]) {
      if (child && typeof child.attrs?.contentHtml === 'string') {
        child.attrs.contentHtml = `<div class="PremiumTeaser-excerpt">${child.attrs.contentHtml}</div>`;
      }
    }
  });

  // Measured once it's on the page and again when its width changes; the
  // content of a teased post only changes if the post is edited.
  const watch = (post: CommentPost & { teaserHtml?: string; teaserStop?: () => void }) => {
    const html = post.attrs.post.contentHtml() || '';
    if (post.teaserHtml === html) return;
    post.teaserStop?.();
    post.teaserStop = undefined;
    post.teaserHtml = html;
    const el = post.element?.querySelector<HTMLElement>('.PremiumTeaser-excerpt');
    if (el) post.teaserStop = watchLines(el, lines());
  };
  extend(CommentPost.prototype, 'oncreate', function (this: CommentPost) {
    watch(this);
  });
  extend(CommentPost.prototype, 'onupdate', function (this: CommentPost) {
    watch(this);
  });
  extend(CommentPost.prototype, 'onremove', function (this: CommentPost & { teaserStop?: () => void }) {
    this.teaserStop?.();
  });

  // The box sits under the first post, inside it, like Kiosk's: it shows
  // wherever that post renders, and a deep link (?near=12) still lands on it.
  extend(CommentPost.prototype, 'content', function (this: CommentPost, content: Mithril.Children[]) {
    const post = this.attrs.post;
    if (post.number() === 1 && teased(post.discussion())) content.push(<TeaserBox />);
  });

  // flarum/mentions offers guests "Reply" on every post; it leads nowhere here.
  extend(CommentPost.prototype, 'actionItems', function (this: CommentPost, items: ItemList<Mithril.Children>) {
    if (teased(this.attrs.post.discussion())) items.remove('reply');
  });

  // Core offers guests "Log in to reply" whatever canReply says: a dead end,
  // since logging in doesn't make them premium. The box's button is the way in.
  extend(DiscussionControls, 'userControls', function (items: ItemList<Mithril.Children>, discussion: Discussion) {
    if (teased(discussion)) items.remove('reply');
  });

  // With the reply control gone a guest's controls menu is empty, and core's
  // SplitDropdown can't render an empty menu.
  extend(DiscussionPage.prototype, 'sidebarItems', function (this: DiscussionPage, items: ItemList<Mithril.Children>) {
    const discussion = this.discussion;
    if (teased(discussion) && DiscussionControls.controls(discussion!, this).isEmpty()) items.remove('controls');
  });

  // The "Write a reply…" placeholder at the end of the stream. PostStream is
  // in a lazy chunk, so it's extended by module name.
  override('flarum/forum/components/PostStream', 'view', function (this: any, original: () => Mithril.Vnode<any, any>) {
    const vnode = original();
    if (teased(this.discussion) && Array.isArray(vnode.children)) {
      vnode.children = (vnode.children as Mithril.Vnode[]).filter((child) => !child || child.key !== 'reply');
    }
    return vnode;
  });
}
