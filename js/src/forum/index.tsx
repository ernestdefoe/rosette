import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import Button from 'flarum/common/components/Button';
import LinkButton from 'flarum/common/components/LinkButton';
import type ItemList from 'flarum/common/utils/ItemList';
import type CommentPost from 'flarum/forum/components/CommentPost';
import type UserPage from 'flarum/forum/components/UserPage';
import type DiscussionComposer from 'flarum/forum/components/DiscussionComposer';
import type Mithril from 'mithril';
import extenders, { NOTIFICATIONS } from './extend';
import ContestCard from './ContestCard';
import { navLabel, t, ui } from './util';

export { extenders as extend };

/*
 * forum.js carries the models, the card under a contest's first post and the wiring. The pages, the
 * entry and rating sheets, the organiser's form and the styles are one lazy chunk (./ui), fetched the
 * first time someone opens a contest.
 */

app.initializers.add('ernestdefoe-rosette', () => {
  extend('flarum/forum/components/IndexSidebar', 'navItems', function (items: ItemList<Mithril.Children>) {
    if (!app.forum.attribute('rosetteNav')) return;
    items.add(
      'rosette',
      <LinkButton href={app.route('rosette.contests')} icon="fas fa-award">
        {navLabel()}
      </LinkButton>,
      75
    );
  });

  extend('flarum/forum/components/UserPage', 'navItems', function (this: UserPage, items: ItemList<Mithril.Children>) {
    if (!this.user || !app.forum.attribute('rosetteNav')) return;
    items.add(
      'rosette',
      <LinkButton href={app.route('user.rosette', { username: this.user.slug() })} icon="fas fa-award">
        {navLabel()}
      </LinkButton>,
      84
    );
  });

  // A new discussion can start as a contest or a game jam. Composers are lazy in Flarum 2, so they are
  // extended by module name, and the choice lives on the composer's body attrs, which survive redraws.
  // Only the discussion composer: a contest needs a discussion of its own, so replies never show this.
  extend('flarum/forum/components/DiscussionComposer', 'headerItems', function (this: DiscussionComposer, items: ItemList<Mithril.Children>) {
    if (!app.forum.attribute('rosetteCanRun')) return;
    const attrs = this.composer.body.attrs;
    const kind: string | undefined = attrs.rosetteContest?.kind;

    items.add(
      'rosette',
      <Button
        className={'Button Button--ua-reset RosetteComposerButton' + (kind ? ' active' : '')}
        icon="fas fa-award"
        onclick={() =>
          ui().then((chunk) => chunk.openKindPicker(kind ?? null, (value: string | null) => (attrs.rosetteContest = value ? { kind: value } : null)))
        }
      >
        {kind ? t(`composer.${kind}`) : t('composer.add')}
      </Button>,
      // Beside the other chips (Tags, Shutter's), before the title, as in a new discussion they all come first.
      5
    );
  });

  extend('flarum/forum/components/DiscussionComposer', 'data', function (this: DiscussionComposer, data: Record<string, unknown>) {
    const draft = this.composer.body.attrs.rosetteContest;
    if (draft) data.rosetteContest = draft;
  });

  // The card under a contest's first post. Unkeyed, like the post's own content: a keyed vnode among
  // unkeyed siblings breaks the post's render.
  extend('flarum/forum/components/CommentPost', 'content', function (this: CommentPost, content: Mithril.Children[]) {
    const post = this.attrs.post;
    const contest = post.number() === 1 ? post.discussion()?.attribute<{ id: number; kind: string; phase: string } | null>('rosetteContest') : null;
    if (contest) content.push(<ContestCard contest={contest} />);
  });

  extend(
    'flarum/forum/components/NotificationGrid',
    'notificationTypes',
    function (items: ItemList<{ name: string; icon: string; label: Mithril.Children }>) {
      Object.keys(NOTIFICATIONS).forEach((name) => items.add(name, { name, icon: NOTIFICATIONS[name], label: t(`settings.${name}`) }));
    }
  );
});
