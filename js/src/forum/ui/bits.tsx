import app from 'flarum/forum/app';
import type Mithril from 'mithril';
import type Contest from '../models/Contest';
import type { Phase } from '../models/Contest';
import type Entry from '../models/Entry';
import username from 'flarum/common/helpers/username';
import { t, tx } from '../util';

/** Criterion colours: the forum's primary colour first, then two that read on light and dark. */
export const CRITERION_COLORS = ['var(--primary-color)', '#c8324b', '#7a5af5', '#1f8a70', '#d9822b', '#3b82c4', '#b5508a', '#6b7a2a'];

/** The judged-show rosette: petals around a disc, two tails. */
export function ribbon(color: string, size: number, tails = true): Mithril.Children {
  const petals = [];
  for (let k = 0; k < 16; k++) {
    const a = (k * Math.PI) / 8;
    petals.push(<circle cx={60 + 34 * Math.cos(a)} cy={50 + 34 * Math.sin(a)} r="11" fill={color} />);
  }
  return (
    <svg className="Rosette-ribbon" viewBox="0 0 120 120" width={size} height={size} aria-hidden="true">
      {tails ? <path d="M44 70 30 116l18-8 10 12 6-46Z" fill={color} opacity=".85" /> : null}
      {tails ? <path d="M76 70l14 46-18-8-10 12-6-46Z" fill={color} opacity=".7" /> : null}
      {petals}
      <circle cx="60" cy="50" r="30" fill="#fff" opacity=".92" />
      <circle cx="60" cy="50" r="22" fill={color} />
    </svg>
  );
}

/** An entry's picture: its cover, its build's cover, or a drawn placeholder in a colour from its id. */
export function cover(entry: Entry): Mithril.Children {
  const src = entry.coverUrl() ?? entry.build()?.cover ?? null;
  if (src) return <img className="Rosette-cover" src={src} alt="" loading="lazy" />;
  const hue = (Number(entry.id()) * 47) % 360;
  return (
    <svg
      className="Rosette-cover"
      viewBox="0 0 160 90"
      aria-hidden="true"
      style={{ background: `linear-gradient(135deg,hsl(${hue} 55% 38%),hsl(${(hue + 200) % 360} 45% 16%))` }}
    >
      <circle cx={40 + ((Number(entry.id()) * 17) % 80)} cy="34" r="8" fill={`hsl(${hue} 90% 85%)`} opacity=".9" />
      <path d="M0 90V66q22-14 44-4t40-6 40 2 36-6V90Z" fill="rgba(0,0,0,.35)" />
    </svg>
  );
}

const ORDER: Phase[] = ['draft', 'upcoming', 'submissions', 'grace', 'judging', 'provisional', 'final'];

export function atLeast(contest: Contest, phase: Phase): boolean {
  return ORDER.indexOf(contest.phase()) >= ORDER.indexOf(phase);
}

/** "2 days 4 hours", "35 minutes": time until a moment, in the reader's words. */
export function remaining(to: Date): string {
  const minutes = Math.max(0, Math.round((to.getTime() - Date.now()) / 60000));
  const days = Math.floor(minutes / 1440);
  const hours = Math.floor((minutes % 1440) / 60);
  if (days > 0) return tx('time.days_hours', { days, hours });
  if (hours > 0) return tx('time.hours_minutes', { hours, minutes: minutes % 60 });
  return tx('time.minutes', { minutes });
}

export function day(date: Date): string {
  return date.toLocaleDateString(app.translator.getLocale() ?? undefined, { month: 'short', day: 'numeric' });
}

export function moment(date: Date): string {
  return date.toLocaleString(app.translator.getLocale() ?? undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
}

/** The four steps a contest goes through, the current one marked. */
export function timeline(contest: Contest): Mithril.Children {
  const phase = contest.phase();
  const steps: [string, string, boolean, boolean][] = [
    [tx('step.upcoming'), day(contest.opensAt()), atLeast(contest, 'submissions'), phase === 'upcoming' || phase === 'draft'],
    [
      tx('step.submissions'),
      `${day(contest.opensAt())} – ${day(contest.submissionsCloseAt())}`,
      atLeast(contest, 'judging'),
      phase === 'submissions' || phase === 'grace',
    ],
    [
      tx('step.judging'),
      phase === 'judging' ? tx('time.left', { time: remaining(contest.judgingCloseAt()) }) : day(contest.judgingCloseAt()),
      atLeast(contest, 'provisional'),
      phase === 'judging',
    ],
    [
      tx('step.results'),
      phase === 'provisional' ? tx('time.provisional', { time: moment(contest.finalAt()) }) : day(contest.finalAt()),
      phase === 'final',
      phase === 'provisional',
    ],
  ];
  return (
    <ol className="Rosette-steps">
      {steps.map(([label, when, done, now]) => (
        <li className={now ? 'is-now' : done ? 'is-done' : ''} aria-current={now ? 'step' : undefined}>
          {label}
          <small>{when}</small>
        </li>
      ))}
    </ol>
  );
}

/** The criteria as one bar, each segment as wide as its weight. */
export function weights(contest: Contest): Mithril.Children {
  return (
    <div className="Rosette-weights" role="list">
      {(contest.criteria() || []).map((criterion, i) =>
        criterion ? (
          <span
            role="listitem"
            style={{ flexGrow: String(criterion.weight()), background: CRITERION_COLORS[i % CRITERION_COLORS.length] }}
            title={criterion.description() ?? ''}
          >
            {criterion.name()} {criterion.weight()}%
          </span>
        ) : null
      )}
    </div>
  );
}

/** Who is on an entry (owner, then team mates who accepted), as names; empty while the contest hides them. */
export function teamNames(entry: Entry): Mithril.Children[] {
  const owner = entry.user();
  const mates = (entry.members() || []).filter((member) => member && member.status() === 'accepted').map((member) => member!.user());
  return [owner, ...mates].filter(Boolean).map((user, i) => [i ? ', ' : null, username(user!)]);
}

/** One plain sentence for a refusal key from the server. */
export function refusal(key: string | null | undefined): Mithril.Children {
  return key ? t(`refused.${key}`) : null;
}
