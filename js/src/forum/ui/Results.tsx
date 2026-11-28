import Component from 'flarum/common/Component';
import username from 'flarum/common/helpers/username';
import type Mithril from 'mithril';
import type Contest from '../models/Contest';
import type Entry from '../models/Entry';
import { t } from '../util';
import { CRITERION_COLORS, cover, ribbon } from './bits';

interface Attrs {
  contest: Contest;
  entries: Entry[];
}

const MEDALS = ['#d4a21a', '#9aa4b1', '#b5733e'];

/** The podium, the category awards and honorable mentions, then every entry with its scores. */
export default class Results extends Component<Attrs> {
  view() {
    const { contest, entries } = this.attrs;
    const ranked = entries.filter((e) => e.placement());
    const podium = ranked.filter((e) => (e.placement() ?? 99) <= 3).slice(0, 3);
    const criteria = (contest.criteria() || []).filter(Boolean);

    return (
      <section>
        {podium.length ? (
          <div className="Rosette-podium">
            {podium.map((entry) => {
              const place = entry.placement()!;
              return (
                <div className={`Rosette-place is-${place}`}>
                  {ribbon(MEDALS[place - 1], place === 1 ? 70 : 54)}
                  {cover(entry)}
                  <div>
                    <b>
                      {t(`place.${Math.min(place, 4)}`, { n: place })} · {entry.title()}
                    </b>
                    <div className="Rosette-note">{this.team(entry)}</div>
                  </div>
                  <div className="Rosette-score" style={{ color: MEDALS[place - 1] }}>
                    {this.num(entry.score())}
                  </div>
                </div>
              );
            })}
          </div>
        ) : (
          <p className="Rosette-empty">{t('results.none')}</p>
        )}
        {this.awards(entries, criteria)}
        <h2>{t('results.every')}</h2>
        <div className="Rosette-scroll">
          <table className="Rosette-table">
            <thead>
              <tr>
                <th className="n">#</th>
                <th>{t('results.entry')}</th>
                <th>{t('results.team')}</th>
                <th className="n">{t('results.score')}</th>
                {contest.format() !== 'community' ? <th className="n">{t('results.judges')}</th> : null}
                {contest.format() !== 'judges' ? <th className="n">{t('results.community')}</th> : null}
                <th className="n">{t(contest.communityStyle() === 'votes' ? 'results.votes' : 'results.ratings')}</th>
                {criteria.length > 1 ? <th>{criteria.map((c) => c!.name()).join(' · ')}</th> : null}
              </tr>
            </thead>
            <tbody>
              {entries.map((entry) => (
                <tr>
                  <td className="n">{entry.placement() ?? '–'}</td>
                  <td>
                    <b>{entry.title()}</b>
                    {entry.disqualified() ? <span className="Rosette-flag is-bad"> {t('entry.disqualified')}</span> : null}
                  </td>
                  <td>{this.team(entry)}</td>
                  <td className="n">
                    <b>{entry.placement() ? this.num(entry.score()) : t('results.unranked')}</b>
                  </td>
                  {contest.format() !== 'community' ? <td className="n">{this.num(entry.judgeScore())}</td> : null}
                  {contest.format() !== 'judges' ? <td className="n">{this.num(entry.communityScore())}</td> : null}
                  <td className="n">{entry.raterCount() ?? '–'}</td>
                  {criteria.length > 1 ? <td>{this.bars(entry, criteria)}</td> : null}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <p className="Rosette-note">
          {t(`results.how.${contest.communityStyle() === 'votes' ? 'votes' : 'ratings'}`, { min: contest.minRatings() })}
        </p>
      </section>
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

  private team(entry: Entry): Mithril.Children {
    const owner = entry.user();
    const mates = (entry.members() || []).filter((member) => member && member.status() === 'accepted').map((member) => member!.user());
    return [owner, ...mates].filter(Boolean).map((user, i) => [i ? ', ' : null, username(user!)]);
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
