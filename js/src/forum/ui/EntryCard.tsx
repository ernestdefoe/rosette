import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import username from 'flarum/common/helpers/username';
import type Mithril from 'mithril';
import type Contest from '../models/Contest';
import type Entry from '../models/Entry';
import { t, tx } from '../util';
import { atLeast, cover, refusal } from './bits';
import { openEntry, openRate } from './modals';

interface Attrs {
  entry: Entry;
  contest: Contest;
  onchange: () => void;
}

/** One entry in the grid: picture, title, who made it (unless hidden), and what the viewer can do with it. */
export default class EntryCard extends Component<Attrs> {
  view() {
    const { entry, contest } = this.attrs;
    const team = this.team(entry);
    const target = entry.target();

    return (
      <article className="Rosette-entry">
        {cover(entry)}
        <div className="Rosette-entryBody">
          <h3>{entry.title()}</h3>
          <div className="Rosette-who">
            <span>{team.length ? team : t('entry.hidden')}</span>
            <span className="Rosette-pill">{t(`type.${entry.type()}`)}</span>
            {entry.late() ? <span className="Rosette-flag">{t('entry.late')}</span> : null}
            {!entry.approved() ? <span className="Rosette-flag">{t('entry.pending')}</span> : null}
            {entry.disqualified() ? <span className="Rosette-flag is-bad">{t('entry.disqualified')}</span> : null}
          </div>
          {entry.description() ? <p className="Rosette-note">{entry.description()}</p> : null}
          {entry.disqualified() && entry.disqualifyReason() ? <p className="Rosette-note">{entry.disqualifyReason()}</p> : null}
          <div className="Rosette-foot">
            {this.status(entry, contest)}
            <div className="Rosette-actions">
              {target ? (
                <a
                  className="Button"
                  href={target}
                  target={entry.type() === 'discussion' ? undefined : '_blank'}
                  rel="noopener noreferrer"
                  onclick={() => this.opened(entry)}
                >
                  {t('entry.open')}
                </a>
              ) : null}
              {this.action(entry, contest)}
            </div>
          </div>
        </div>
      </article>
    );
  }

  private team(entry: Entry): Mithril.Children[] {
    const owner = entry.user();
    if (!owner) return [];
    const mates = (entry.members() || []).filter((member) => member && member.status() === 'accepted').map((member) => member!.user());
    return [owner, ...mates].filter(Boolean).map((user, i) => [i ? ', ' : null, username(user!)]);
  }

  private status(entry: Entry, contest: Contest): Mithril.Children {
    if (entry.isMine()) return <span className="Rosette-note">{t('entry.yours')}</span>;
    if (contest.phase() !== 'judging') return null;
    if (Object.keys(entry.myRating() || {}).length || entry.myVote())
      return <span className="Rosette-done">✓ {t(entry.myVote() ? 'entry.voted' : 'entry.rated')}</span>;
    if (entry.rateRefusal() === 'not_opened') return <span className="Rosette-note">{t('entry.open_first')}</span>;
    return null;
  }

  private action(entry: Entry, contest: Contest): Mithril.Children {
    const { onchange } = this.attrs;
    if (entry.canEdit()) {
      return (
        <Button className="Button" onclick={() => openEntry(contest, entry, onchange)}>
          {t('entry.edit')}
        </Button>
      );
    }
    if (contest.phase() !== 'judging' || entry.isMine()) return null;

    const refused = entry.rateRefusal();
    if (refused && refused !== 'not_opened') return <span className="Rosette-note">{refusal(refused)}</span>;

    if (contest.communityStyle() === 'votes' && !contest.isJudge()) {
      return (
        <Button className={'Button' + (entry.myVote() ? '' : ' Button--primary')} disabled={!!refused} onclick={() => this.vote(entry)}>
          {t(entry.myVote() ? 'entry.unvote' : 'entry.vote')}
        </Button>
      );
    }
    const rated = Object.keys(entry.myRating() || {}).length > 0;
    return (
      <Button
        className="Button"
        disabled={!!refused}
        title={refused ? tx(`refused.${refused}`) : undefined}
        onclick={() => openRate(entry, contest, onchange)}
      >
        {t(rated ? 'entry.change' : contest.isJudge() ? 'entry.score' : 'entry.rate')}
      </Button>
    );
  }

  /** Opening an entry is recorded first (a contest can require it before rating). */
  private opened(entry: Entry): void {
    if (!app.session.user || entry.opened()) return;
    app
      .request({ method: 'POST', url: `${app.forum.attribute('apiUrl')}/rosette-entries/${entry.id()}/open` })
      .then((payload) => {
        app.store.pushPayload(payload as any);
        m.redraw();
      })
      .catch(() => {
        /* app.request already showed the alert */
      });
  }

  private vote(entry: Entry): void {
    app
      .request({ method: entry.myVote() ? 'DELETE' : 'POST', url: `${app.forum.attribute('apiUrl')}/rosette-entries/${entry.id()}/vote` })
      .then((payload) => {
        app.store.pushPayload(payload as any);
        this.attrs.onchange();
      })
      .catch(() => {
        /* app.request already showed the alert */
      });
  }
}
