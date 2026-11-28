import app from 'flarum/forum/app';
import FormModal, { type IFormModalAttrs } from 'flarum/common/components/FormModal';
import Button from 'flarum/common/components/Button';
import Stream from 'flarum/common/utils/Stream';
import username from 'flarum/common/helpers/username';
import type Group from 'flarum/common/models/Group';
import type User from 'flarum/common/models/User';
import type Mithril from 'mithril';
import type Contest from '../models/Contest';
import type { EntryType } from '../models/Contest';
import { t, tx } from '../util';
import { atLeast } from './bits';
import UserPicker from './UserPicker';
import { has } from '../../common/runtime';

interface Attrs extends IFormModalAttrs {
  contest: Contest;
  onchange: () => void;
}

interface CriterionRow {
  id?: string;
  name: string;
  weight: number;
  description: string;
}

type Value = string | number | boolean | null;

const TYPES: EntryType[] = ['link', 'discussion', 'file', 'build'];

/** `2026-12-05T18:00` in the organiser's own time zone, for a datetime-local field. */
function local(date: Date): string {
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/** The organiser's settings: kind and theme, schedule, entries, judging and criteria, fair play, prizes. */
export default class EditorModal extends FormModal<Attrs> {
  private f: Record<string, Stream<Value>> = {};
  private types: EntryType[] = [];
  private criteria: CriterionRow[] = [];
  private judges: User[] = [];
  private enterGroups: string[] = [];
  private voteGroups: string[] = [];
  private badges: { id: string; name: string }[] = [];

  oninit(vnode: Mithril.Vnode<Attrs, this>) {
    super.oninit(vnode);
    const c = this.attrs.contest;
    const fields: Record<string, unknown> = {
      kind: c.kind(),
      theme: c.theme() ?? '',
      opensAt: local(c.opensAt()),
      submissionsCloseAt: local(c.submissionsCloseAt()),
      graceMinutes: c.graceMinutes(),
      judgingCloseAt: local(c.judgingCloseAt()),
      provisionalHours: c.provisionalHours(),
      teamSize: c.teamSize(),
      entriesPerMember: c.entriesPerMember(),
      linkHosts: c.linkHosts() ?? '',
      fileMaxMb: c.fileMaxMb(),
      moderateEntries: c.moderateEntries(),
      format: c.format(),
      communityStyle: c.communityStyle(),
      votesPerMember: c.votesPerMember(),
      judgeWeight: c.judgeWeight(),
      scale: c.scale(),
      normalize: c.normalize(),
      minRatings: c.minRatings(),
      trimOutliers: c.trimOutliers(),
      categoryAwards: c.categoryAwards(),
      hideEntrants: c.hideEntrants(),
      requireOpen: c.requireOpen(),
      leastRatedFirst: c.leastRatedFirst(),
      liveCounts: c.liveCounts(),
      voterMinDays: c.voterMinDays(),
      voterMinPosts: c.voterMinPosts(),
      voterMinTrust: c.voterMinTrust() ?? '',
      rewardBadgeId: c.rewardBadgeId() ?? '',
      points1: c.rewardPoints()[0] ?? '',
      points2: c.rewardPoints()[1] ?? '',
      points3: c.rewardPoints()[2] ?? '',
    };
    Object.entries(fields).forEach(([key, value]) => (this.f[key] = Stream(value)));
    this.types = [...c.entryTypes()];
    this.criteria = (c.criteria() || [])
      .filter(Boolean)
      .map((cr) => ({ id: cr!.id(), name: cr!.name(), weight: cr!.weight(), description: cr!.description() ?? '' }));
    this.judges = (c.judges() || []).filter(Boolean) as User[];
    this.enterGroups = c.enterGroupIds().map(String);
    this.voteGroups = c.voteGroupIds().map(String);
    if (has('fof-badges') && this.sources().includes('badges') && app.forum.attribute('rosetteCanAttachPrizes')) this.loadBadges();
  }

  className() {
    return 'RosetteEditorModal Modal--large';
  }

  title() {
    return t('editor.title');
  }

  content() {
    return (
      <div className="Modal-body Rosette RosetteForm">
        {this.basics()}
        {this.schedule()}
        {this.entries()}
        {this.judging()}
        {this.fairPlay()}
        {app.forum.attribute('rosetteCanAttachPrizes') ? this.prizes() : null}
        <div className="Rosette-actions" style={{ justifyContent: 'flex-end' }}>
          <Button className="Button Button--primary" type="submit" loading={this.loading}>
            {t('editor.save')}
          </Button>
        </div>
      </div>
    );
  }

  private sources(): string[] {
    return app.forum.attribute<string[]>('rosetteSources') || [];
  }

  private number(key: string, label: string, min: number, max: number, help?: Mithril.Children): Mithril.Children {
    return (
      <div className="Form-group">
        <label for={`rosette-${key}`}>{label}</label>
        <input id={`rosette-${key}`} className="FormControl" type="number" inputmode="numeric" min={min} max={max} bidi={this.f[key]} />
        {help ? <p className="helpText">{help}</p> : null}
      </div>
    );
  }

  private check(key: string, label: Mithril.Children, help?: Mithril.Children): Mithril.Children {
    return (
      <label className="checkbox">
        <input type="checkbox" checked={!!this.f[key]()} onchange={(e: Event) => this.f[key]((e.target as HTMLInputElement).checked)} />
        <span>
          {label}
          {help ? (
            <small className="Rosette-note" style={{ display: 'block' }}>
              {help}
            </small>
          ) : null}
        </span>
      </label>
    );
  }

  private segment(key: string, values: string[], prefix: string): Mithril.Children {
    return (
      <div className="Rosette-seg" role="radiogroup">
        {values.map((value) => (
          <Button
            className={'Button' + (String(this.f[key]()) === value ? ' active' : '')}
            role="radio"
            aria-checked={String(this.f[key]()) === value}
            onclick={() => this.f[key](value)}
          >
            {t(`${prefix}.${value}`)}
          </Button>
        ))}
      </div>
    );
  }

  private basics(): Mithril.Children {
    return (
      <fieldset>
        <legend>{t('editor.basics')}</legend>
        {this.attrs.contest.published() ? null : this.segment('kind', ['contest', 'jam'], 'kind')}
        <div className="Form-group">
          <label for="rosette-theme">{t('editor.theme')}</label>
          <input id="rosette-theme" className="FormControl" maxlength={120} bidi={this.f.theme} />
          <p className="helpText">{t('editor.theme_help')}</p>
        </div>
      </fieldset>
    );
  }

  private schedule(): Mithril.Children {
    const date = (key: string, label: string) => (
      <div className="Form-group">
        <label for={`rosette-${key}`}>{label}</label>
        <input id={`rosette-${key}`} className="FormControl" type="datetime-local" required bidi={this.f[key]} />
      </div>
    );
    return (
      <fieldset>
        <legend>{t('editor.schedule')}</legend>
        <div className="Rosette-two">
          {date('opensAt', tx('editor.opens'))}
          {date('submissionsCloseAt', tx('editor.closes'))}
          {this.number('graceMinutes', tx('editor.grace'), 0, 1440, t('editor.grace_help'))}
          {date('judgingCloseAt', tx('editor.judging_closes'))}
          {this.number('provisionalHours', tx('editor.provisional'), 0, 336, t('editor.provisional_help'))}
        </div>
      </fieldset>
    );
  }

  private entries(): Mithril.Children {
    const available = TYPES.filter((type) =>
      type === 'file' ? this.sources().includes('file') : type === 'build' ? this.sources().includes('build') : true
    );
    return (
      <fieldset>
        <legend>{t('editor.entries')}</legend>
        <div className="Rosette-two">
          {available.map((type) => (
            <label className="checkbox">
              <input
                type="checkbox"
                checked={this.types.includes(type)}
                onchange={(e: Event) => {
                  this.types = (e.target as HTMLInputElement).checked ? [...this.types, type] : this.types.filter((x) => x !== type);
                }}
              />
              <span>
                {t(`type.${type}`)}
                <small className="Rosette-note" style={{ display: 'block' }}>
                  {t(`editor.type_help.${type}`)}
                </small>
              </span>
            </label>
          ))}
        </div>
        <div className="Rosette-two">
          {this.number('teamSize', tx('editor.team_size'), 1, 20)}
          {this.number('entriesPerMember', tx('editor.entries_per_member'), 1, 10)}
          {this.types.includes('file') ? this.number('fileMaxMb', tx('editor.file_max'), 1, 2048) : null}
        </div>
        {this.types.includes('link') ? (
          <div className="Form-group">
            <label for="rosette-hosts">{t('editor.hosts')}</label>
            <input id="rosette-hosts" className="FormControl" placeholder="itch.io, github.com" bidi={this.f.linkHosts} />
            <p className="helpText">{t('editor.hosts_help')}</p>
          </div>
        ) : null}
        {this.check('moderateEntries', t('editor.moderate'))}
        {this.groupPicker(this.enterGroups, tx('editor.enter_groups'), (ids) => (this.enterGroups = ids))}
      </fieldset>
    );
  }

  private judging(): Mithril.Children {
    const format = this.f.format();
    const locked = atLeast(this.attrs.contest, 'judging') && !app.forum.attribute('rosetteCanManage');
    return (
      <fieldset disabled={locked}>
        <legend>{t('editor.judging')}</legend>
        {locked ? <p className="helpText">{t('editor.locked')}</p> : null}
        {this.segment('format', ['judges', 'community', 'mixed'], 'editor.format')}
        {format === 'mixed' ? (
          <div className="Form-group">
            <label for="rosette-mix">{t('editor.mix', { judges: this.f.judgeWeight(), community: 100 - Number(this.f.judgeWeight()) })}</label>
            <input
              id="rosette-mix"
              type="range"
              min="10"
              max="90"
              step="5"
              value={this.f.judgeWeight()}
              oninput={(e: Event) => this.f.judgeWeight(Number((e.target as HTMLInputElement).value))}
            />
          </div>
        ) : null}
        {format !== 'community' ? this.judgePicker() : null}
        {format !== 'community' && this.judges.length >= 3 ? this.check('normalize', t('editor.normalize'), t('editor.normalize_help')) : null}
        {format !== 'judges' ? this.segment('communityStyle', ['ratings', 'votes'], 'editor.style') : null}
        <div className="Rosette-two">
          {format !== 'judges' && this.f.communityStyle() === 'votes' ? this.number('votesPerMember', tx('editor.votes_per_member'), 1, 20) : null}
          {format !== 'judges' && this.f.communityStyle() === 'ratings'
            ? this.number('minRatings', tx('editor.min_ratings'), 0, 100, t('editor.min_ratings_help'))
            : null}
          <div className="Form-group">
            <label>{t('editor.scale')}</label>
            {this.segment('scale', ['5', '10'], 'editor.scale_of')}
          </div>
        </div>
        {this.criteriaEditor()}
        {this.check('categoryAwards', t('editor.category_awards'))}
      </fieldset>
    );
  }

  private criteriaEditor(): Mithril.Children {
    const total = this.criteria.reduce((sum, c) => sum + (Number(c.weight) || 0), 0);
    return (
      <div className="Form-group">
        <label>{t('editor.criteria')}</label>
        <div style={{ display: 'grid', gap: '8px' }}>{this.criteria.map((row, i) => this.criterionRow(row, i))}</div>
        <div className="Rosette-actions" style={{ justifyContent: 'space-between', marginTop: '8px' }}>
          <span className={'Rosette-total ' + (total === 100 ? 'is-ok' : 'is-bad')}>
            {t(total === 100 ? 'editor.total_ok' : 'editor.total_bad', { total })}
          </span>
          <Button
            className="Button"
            icon="fas fa-plus"
            disabled={this.criteria.length >= 8}
            onclick={() => this.criteria.push({ name: '', weight: 0, description: '' })}
          >
            {t('editor.add_criterion')}
          </Button>
        </div>
      </div>
    );
  }

  private criterionRow(row: CriterionRow, i: number): Mithril.Children {
    return (
      <div className="Rosette-critRow">
        <input
          className="FormControl"
          aria-label={tx('editor.criterion_name')}
          maxlength={60}
          value={row.name}
          oninput={(e: Event) => (row.name = (e.target as HTMLInputElement).value)}
        />
        <input
          className="FormControl"
          type="number"
          inputmode="numeric"
          aria-label={tx('editor.criterion_weight')}
          min="0"
          max="100"
          value={row.weight}
          oninput={(e: Event) => (row.weight = Number((e.target as HTMLInputElement).value))}
        />
        <Button
          className="Button Button--icon"
          icon="fas fa-xmark"
          aria-label={tx('editor.remove_criterion', { name: row.name })}
          disabled={this.criteria.length < 2}
          onclick={() => this.criteria.splice(i, 1)}
        />
      </div>
    );
  }

  private judgePicker(): Mithril.Children {
    return (
      <div className="Form-group">
        <label for="rosette-judges">{t('editor.judges')}</label>
        <div className="Rosette-userPick">
          {this.judges.map((user) => (
            <span className="Rosette-pill">
              {username(user)}
              <button
                type="button"
                aria-label={tx('editor.remove_judge', { name: user.displayName() })}
                onclick={() => (this.judges = this.judges.filter((j) => j !== user))}
              >
                ×
              </button>
            </span>
          ))}
        </div>
        <UserPicker
          id="rosette-judges"
          placeholder={tx('editor.add_judge')}
          exclude={this.judges.map((j) => String(j.id()))}
          onpick={(user: User) => this.judges.push(user)}
        />
      </div>
    );
  }

  private fairPlay(): Mithril.Children {
    return (
      <fieldset>
        <legend>{t('editor.fair_play')}</legend>
        {this.check('hideEntrants', t('editor.hide_entrants'), t('editor.hide_entrants_help'))}
        {this.check('requireOpen', t('editor.require_open'))}
        {this.check('leastRatedFirst', t('editor.least_rated_first'), t('editor.least_rated_first_help'))}
        {this.check('trimOutliers', t('editor.trim'), t('editor.trim_help'))}
        {this.check('liveCounts', t('editor.live_counts'))}
        <div className="Rosette-two">
          {this.number('voterMinDays', tx('editor.voter_days'), 0, 3650)}
          {this.number('voterMinPosts', tx('editor.voter_posts'), 0, 100000)}
          {this.number('voterMinTrust', tx('editor.voter_trust'), 0, 10, t('editor.voter_trust_help'))}
        </div>
        {this.groupPicker(this.voteGroups, tx('editor.vote_groups'), (ids) => (this.voteGroups = ids))}
      </fieldset>
    );
  }

  private prizes(): Mithril.Children {
    const sources = this.sources();
    return (
      <fieldset>
        <legend>{t('editor.prizes')}</legend>
        {sources.includes('badges') ? (
          <div className="Form-group">
            <label for="rosette-badge">{t('editor.badge')}</label>
            <select
              id="rosette-badge"
              className="FormControl"
              value={String(this.f.rewardBadgeId() ?? '')}
              onchange={(e: Event) => this.f.rewardBadgeId((e.target as HTMLSelectElement).value)}
            >
              <option value="">{tx('editor.no_badge')}</option>
              {this.badges.map((b) => (
                <option value={b.id}>{b.name}</option>
              ))}
            </select>
          </div>
        ) : null}
        {sources.includes('points') ? (
          <div className="Rosette-two">{[1, 2, 3].map((n) => this.number(`points${n}`, tx('editor.points', { place: n }), 0, 100000))}</div>
        ) : null}
        <p className="helpText">{t('editor.prizes_help')}</p>
      </fieldset>
    );
  }

  private groupPicker(selected: string[], label: string, set: (ids: string[]) => void): Mithril.Children {
    const groups = app.store.all<Group>('groups').filter((g) => g.id() !== '2');
    return (
      <div className="Form-group">
        <label>{label}</label>
        <div className="Rosette-two">
          {groups.map((group) => (
            <label className="checkbox">
              <input
                type="checkbox"
                checked={selected.includes(String(group.id()))}
                onchange={(e: Event) =>
                  set((e.target as HTMLInputElement).checked ? [...selected, String(group.id())] : selected.filter((id) => id !== String(group.id())))
                }
              />
              <span>{group.namePlural()}</span>
            </label>
          ))}
        </div>
        <p className="helpText">{t('editor.groups_help')}</p>
      </div>
    );
  }

  private loadBadges(): void {
    app
      .request<{ data: { id: string; attributes: { name: string } }[] }>({ method: 'GET', url: `${app.forum.attribute('apiUrl')}/badges` })
      .then((r) => {
        this.badges = r.data.map((b) => ({ id: b.id, name: b.attributes.name }));
        m.redraw();
      })
      .catch(() => {
        /* app.request already showed the alert */
      });
  }

  onsubmit(e: SubmitEvent) {
    e.preventDefault();
    const attributes = { ...this.scheduleAttributes(), ...this.entryAttributes(), ...this.scoringAttributes(), ...this.prizeAttributes() };

    this.loading = true;
    this.attrs.contest
      .save(attributes)
      .then(() => {
        this.attrs.onchange();
        this.hide();
      })
      .catch(() => {
        /* the alert says what to fix */
      })
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }

  private num(key: string): number | null {
    const value = this.f[key]();
    return value === '' || value === null ? null : Number(value);
  }

  /** Only the dates the organiser changed: the stored ones carry seconds a datetime field can't show. */
  private scheduleAttributes(): Record<string, unknown> {
    const c = this.attrs.contest;
    const out: Record<string, unknown> = { graceMinutes: this.num('graceMinutes'), provisionalHours: this.num('provisionalHours') };
    const dates: [string, Date][] = [
      ['opensAt', c.opensAt()],
      ['submissionsCloseAt', c.submissionsCloseAt()],
      ['judgingCloseAt', c.judgingCloseAt()],
    ];
    // Once results are out the schedule is fixed (the server refuses a change).
    if (c.resultsAt()) return {};
    dates.forEach(([key, stored]) => {
      if (this.f[key]() !== local(stored)) out[key] = new Date(this.f[key]()).toISOString();
    });
    return out;
  }

  private entryAttributes(): Record<string, unknown> {
    const f = this.f;
    return {
      ...(this.attrs.contest.published() ? {} : { kind: f.kind() }),
      theme: f.theme() || null,
      entryTypes: this.types,
      teamSize: this.num('teamSize'),
      entriesPerMember: this.num('entriesPerMember'),
      linkHosts: f.linkHosts() || null,
      fileMaxMb: this.num('fileMaxMb'),
      moderateEntries: f.moderateEntries(),
      hideEntrants: f.hideEntrants(),
      requireOpen: f.requireOpen(),
      leastRatedFirst: f.leastRatedFirst(),
      liveCounts: f.liveCounts(),
      trimOutliers: f.trimOutliers(),
      voterMinDays: this.num('voterMinDays'),
      voterMinPosts: this.num('voterMinPosts'),
      voterMinTrust: this.num('voterMinTrust'),
      enterGroupIds: this.enterGroups.map(Number),
      voteGroupIds: this.voteGroups.map(Number),
    };
  }

  /** Scoring, unless judging has started (then only managers may change it, and it's logged). */
  private scoringAttributes(): Record<string, unknown> {
    if (atLeast(this.attrs.contest, 'judging') && !app.forum.attribute('rosetteCanManage')) return {};
    const f = this.f;
    return {
      format: f.format(),
      communityStyle: f.communityStyle(),
      votesPerMember: this.num('votesPerMember'),
      judgeWeight: this.num('judgeWeight'),
      scale: Number(f.scale()),
      normalize: f.normalize(),
      minRatings: this.num('minRatings'),
      categoryAwards: f.categoryAwards(),
      criteriaInput: this.criteria.map((c) => ({ id: c.id, name: c.name, weight: Number(c.weight), description: c.description })),
      judgeIds: this.judges.map((j) => Number(j.id())),
    };
  }

  private prizeAttributes(): Record<string, unknown> {
    if (!app.forum.attribute('rosetteCanAttachPrizes')) return {};
    const out: Record<string, unknown> = {};
    if (this.sources().includes('badges')) out.rewardBadgeId = this.num('rewardBadgeId');
    if (this.sources().includes('points'))
      out.rewardPoints = [this.num('points1'), this.num('points2'), this.num('points3')].filter((n) => n !== null);
    return out;
  }
}
