import Component from 'flarum/common/Component';
import type Mithril from 'mithril';
import type Contest from '../models/Contest';
import type Entry from '../models/Entry';
import { t } from '../util';
import { CRITERION_COLORS, cover, ribbon, teamNames } from './bits';

interface Attrs {
  contest: Contest;
  entries: Entry[];
}

const MEDALS = ['#d4a21a', '#9aa4b1', '#b5733e'];

/** The podium, the category awards and honorable mentions, then every entry with its scores. */
export default class Results extends Component<Attrs> {
  view() {
    const { contest, entries } = this.attrs;
    const podium = entries.filter((e) => (e.placement() ?? 99) <= 3).slice(0, 3);
    const criteria = (contest.criteria() || []).filter(Boolean);

    return (
      <section>
        {podium.length ? (
          <div className="Rosette-podium">{podium.map((entry) => this.place(entry))}</div>
        ) : (
          <p className="Rosette-empty">{t('results.none')}</p>
        )}
        {this.awards(entries, criteria)}
        <h2>{t('results.every')}</h2>
        <div className="Rosette-scroll">{this.table(contest, entries, criteria)}</div>
        <p className="Rosette-note">
          {t(`results.how.${contest.communityStyle() === 'votes' ? 'votes' : 'ratings'}`, { min: contest.minRatings() })}
        </p>
      </section>
    );
  }

  private place(entry: Entry): Mithril.Children {
    const place = entry.placement()!;
    return (
      <div className={`Rosette-place is-${place}`}>
        {ribbon(MEDALS[place - 1], place === 1 ? 70 : 54)}
        {cover(entry)}
        <div>
          <b>
            {t(`place.${Math.min(place, 4)}`, { n: place })} · {entry.title()}
          </b>
          <div className="Rosette-note">{teamNames(entry)}</div>
        </div>
        <div className="Rosette-score" style={{ color: MEDALS[place - 1] }}>
          {this.num(entry.score())}
        </div>
      </div>
    );
  }

  private table(contest: Contest, entries: Entry[], criteria: ReturnType<Contest['criteria']>): Mithril.Children {
    const judges = contest.format() !== 'community';
    const community = contest.format() !== 'judges';
    const bars = (criteria || []).length > 1;
    return (
      <table className="Rosette-table">
        <thead>
          <tr>
            <th className="n">#</th>
            <th>{t('results.entry')}</th>
            <th>{t('results.team')}</th>
            <th className="n">{t('results.score')}</th>
            {judges ? <th className="n">{t('results.judges')}</th> : null}
            {community ? <th className="n">{t('results.community')}</th> : null}
            <th className="n">{t(contest.communityStyle() === 'votes' ? 'results.votes' : 'results.ratings')}</th>
            {bars ? <th>{(criteria || []).map((c) => c!.name()).join(' · ')}</th> : null}
          </tr>
        </thead>
        <tbody>{entries.map((entry) => this.row(entry, judges, community, bars ? criteria : null))}</tbody>
      </table>
    );
  }

  private row(entry: Entry, judges: boolean, community: boolean, criteria: ReturnType<Contest['criteria']> | null): Mithril.Children {
    return (
      <tr>
        <td className="n">{entry.placement() ?? '–'}</td>
        <td>
          <b>{entry.title()}</b>
          {entry.disqualified() ? <span className="Rosette-flag is-bad"> {t('entry.disqualified')}</span> : null}
        </td>
        <td>{teamNames(entry)}</td>
        <td className="n">
          <b>{entry.placement() ? this.num(entry.score()) : t('results.unranked')}</b>
        </td>
        {judges ? <td className="n">{this.num(entry.judgeScore())}</td> : null}
        {community ? <td className="n">{this.num(entry.communityScore())}</td> : null}
        <td className="n">{entry.raterCount() ?? '–'}</td>
        {criteria ? <td>{this.bars(entry, criteria)}</td> : null}
      </tr>
    );
  }

  private awards(entries: Entry[], criteria: ReturnType<Contest['criteria']>): Mithril.Children {
    const items: Mithril.Children[] = [];
    (criteria || []).forEach((criterion, i) => {
      const winners = entries.filter((e) => (e.awards() || []).includes(Number(criterion!.id())));
      if (winners.length)
        items.push(
          <div className="Rosette-award">
            {ribbon(CRITERION_COLORS[i % CRITERION_COLORS.length], 30)}
            <div>
              <b>{t('results.best', { criterion: criterion!.name() })}</b>
              <div className="Rosette-note">{winners.map((w) => w.title()).join(', ')}</div>
            </div>
          </div>
        );
    });
    entries
      .filter((e) => e.mention())
      .forEach((entry) =>
        items.push(
          <div className="Rosette-award">
            {ribbon('#9aa4b1', 30)}
            <div>
              <b>{entry.mention()}</b>
              <div className="Rosette-note">{entry.title()}</div>
            </div>
          </div>
        )
      );
    return items.length ? <div className="Rosette-awards">{items}</div> : null;
  }

  /** Each criterion's score (0–100) as a small bar, in the criterion's colour. */
  private bars(entry: Entry, criteria: ReturnType<Contest['criteria']>): Mithril.Children {
    const scores = entry.criterionScores() || {};
    return (
      <div className="Rosette-bars">
        {(criteria || []).map((criterion, i) => {
          const value = scores[String(criterion!.id())] ?? 0;
          return (
            <i
              title={`${criterion!.name()} ${value.toFixed(1)}`}
              style={{ width: `${Math.max(4, value * 0.4)}px`, background: CRITERION_COLORS[i % CRITERION_COLORS.length] }}
            />
          );
        })}
      </div>
    );
  }

  private num(value: number | null | undefined): string {
    return value === null || value === undefined ? '–' : value.toFixed(1);
  }
}
