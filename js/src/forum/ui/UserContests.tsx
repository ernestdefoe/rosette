import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Link from 'flarum/common/components/Link';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import type User from 'flarum/common/models/User';
import type Mithril from 'mithril';
import type Entry from '../models/Entry';
import { t } from '../util';
import { cover } from './bits';

/** A member's profile tab: the entries they made or were on the team of, newest first, with any place. */
export default class UserContests extends Component<{ user: User }> {
  private entries: Entry[] | null = null;

  oninit(vnode: Mithril.Vnode<{ user: User }, this>) {
    super.oninit(vnode);
    app.store
      .find<Entry[]>('rosette-entries', {
        filter: { user: String(this.attrs.user.id()) },
        include: 'contest.discussion',
        sort: '-createdAt',
        page: { limit: 50 },
      })
      .then((entries) => (this.entries = [...entries]))
      .catch(() => (this.entries = []))
      .finally(() => m.redraw());
  }

  view() {
    if (this.entries === null) return <LoadingIndicator />;
    if (!this.entries.length) return <p className="Rosette-empty">{t('profile.none')}</p>;
    return (
      <div className="Rosette Rosette-list">
        {this.entries.map((entry) => {
          const contest = entry.contest() || null;
          return (
            <Link className="Rosette-row" href={contest ? app.route('rosette.contest', { id: contest.id() }) : '#'}>
              <div style={{ width: '96px', flex: 'none', borderRadius: '6px', overflow: 'hidden' }}>{cover(entry)}</div>
              <div style={{ flex: '1' }}>
                <h3>{entry.title()}</h3>
                <div className="Rosette-who">
                  <span>{(contest?.discussion() || null)?.title()}</span>
                  {entry.placement() ? (
                    <span className="Rosette-pill">{t(`place.${Math.min(entry.placement()!, 4)}`, { n: entry.placement() })}</span>
                  ) : null}
                </div>
              </div>
            </Link>
          );
        })}
      </div>
    );
  }
}
