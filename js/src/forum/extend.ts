import app from 'flarum/forum/app';
import Extend from 'flarum/common/extenders';
import Notification from 'flarum/forum/components/Notification';
import type Discussion from 'flarum/common/models/Discussion';
import Contest from './models/Contest';
import Criterion from './models/Criterion';
import Entry from './models/Entry';
import EntryMember from './models/EntryMember';
import { t, ui } from './util';

/*
 * The declarative half of the forum: models, routes (the pages are a lazy chunk) and notification
 * components.
 */

export const NOTIFICATIONS: Record<string, string> = {
  rosetteJudging: 'fas fa-scale-balanced',
  rosetteResults: 'fas fa-award',
  rosetteTeam: 'fas fa-user-plus',
};

function place(n: number) {
  return t(`place.${Math.min(n, 4)}`, { n });
}

function notificationComponent(type: string) {
  return class extends Notification {
    icon() {
      return NOTIFICATIONS[type];
    }
    href() {
      const data = this.attrs.notification.content<{ contest?: number }>();
      return data?.contest ? app.route('rosette.contest', { id: String(data.contest) }) : app.route('rosette.contests');
    }
    content() {
      const notification = this.attrs.notification;
      const data = notification.content<{ judge?: boolean; place?: number | null }>() ?? {};
      const title = (notification.subject() as Discussion | null)?.title?.() ?? '';
      if (type === 'rosetteJudging') return t(data.judge ? 'notifications.judge' : 'notifications.judging', { title });
      if (type === 'rosetteTeam') return t('notifications.team', { name: (notification.fromUser() || null)?.displayName() ?? '', title });
      return data.place ? t('notifications.placed', { place: place(data.place), title }) : t('notifications.results', { title });
    }
    excerpt() {
      return null;
    }
  };
}

const page = (name: 'ContestsPage' | 'ContestPage') => () => ui().then(async (chunk) => (await chunk.loadCore(), { default: chunk[name] }));

const extenders = [
  new Extend.Store()
    .add('rosette-contests', Contest)
    .add('rosette-entries', Entry)
    .add('rosette-criteria', Criterion)
    .add('rosette-entry-members', EntryMember),
  new Extend.Routes()
    .add('rosette.contests', '/rosette', page('ContestsPage'))
    .add('rosette.contest', '/rosette/:id', page('ContestPage'))
    .add('user.rosette', '/u/:username/contests', () =>
      ui().then(async (chunk) => (await chunk.loadCore(), { default: await chunk.userContestsPage() }))
    ),
  Object.keys(NOTIFICATIONS).reduce((ext, type) => ext.add(type, notificationComponent(type)), new Extend.Notification()),
];

export default extenders;
