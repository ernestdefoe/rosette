import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import Button from 'flarum/common/components/Button';
import Link from 'flarum/common/components/Link';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import username from 'flarum/common/helpers/username';
import type Mithril from 'mithril';
import type Contest from '../models/Contest';
import type Entry from '../models/Entry';
import { t, tx } from '../util';
import { IndexSidebar, PageStructure } from './core';
import { atLeast, refusal, remaining, ribbon, timeline, weights } from './bits';
import EntryCard from './EntryCard';
import Results from './Results';
import { openEditor, openEntry, openIntegrity, openRate } from './modals';

const PAGE = 24;
type Tab = 'entries' | 'results';

/** `/rosette/:id`: one contest. The hero, what the viewer can do now, the entries, the results. */
export default class ContestPage extends Page {
  contest: Contest | null = null;
  entries: Entry[] = [];
  private loading = true;
  private more = false;
  private tab: Tab = 'entries';

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);
    this.bodyClass = 'RosettePage-body';
    this.load();
  }

  /** The contest, then a page of its entries in the viewer's own order (or by place once results are out). */
  load(): void {
    this.loading = true;
    app.store
      .find<Contest>('rosette-contests', m.route.param('id'), { include: 'discussion,user,criteria,judges' })
      .then((contest) => {
        this.contest = contest;
        app.setTitle((contest.discussion() || null)?.title() ?? tx('page.title'));
        if (atLeast(contest, 'provisional')) this.tab = 'results';
        return this.loadEntries(0);
      })
      .catch(() => {
        this.loading = false;
        this.contest = null;
        m.redraw();
      });
  }

  loadEntries(offset: number): Promise<void> {
    const contest = this.contest!;
    const order = atLeast(contest, 'provisional') ? 'results' : 'shuffle';
    return app.store
      .find<Entry[]>('rosette-entries', { filter: { contest: contest.id()!, order }, include: 'members.user,user', page: { offset, limit: PAGE } })
      .then((entries) => {
        this.entries = offset ? [...this.entries, ...entries] : [...entries];
        this.more = !!entries.payload?.links?.next;
      })
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }

  /** After something changed the contest (an entry, a rating, settings): read it again. */
  refresh = (): void => {
    if (!this.contest) return;
    app.store.find<Contest>('rosette-contests', this.contest.id()!, { include: 'criteria,judges' }).then(() => this.loadEntries(0));
  };

  view() {
    return (
      <PageStructure className="RosettePage" sidebar={() => <IndexSidebar />}>
        <div className="Rosette">
          {this.contest ? this.page(this.contest) : this.loading ? <LoadingIndicator /> : <p className="Rosette-empty">{t('page.gone')}</p>}
        </div>
      </PageStructure>
    );
  }

  private page(contest: Contest): Mithril.Children {
    const results = atLeast(contest, 'provisional');
    return [
      this.hero(contest),
      contest.canEdit() ? this.organiser(contest) : null,
      this.panel(contest),
      results ? (
        <nav className="Rosette-tabs" role="tablist">
          {(['results', 'entries'] as Tab[]).map((tab) => (
            <Button
              className={'Button' + (this.tab === tab ? ' active' : '')}
              role="tab"
              aria-selected={this.tab === tab}
              onclick={() => (this.tab = tab)}
            >
              {t(`tabs.${tab}`)}
            </Button>
          ))}
        </nav>
      ) : null,
      results && this.tab === 'results' ? <Results contest={contest} entries={this.entries} /> : this.grid(contest),
    ];
  }

  private hero(contest: Contest): Mithril.Children {
    const discussion = contest.discussion();
    const theme = contest.theme();
    const judges = contest.judges() || [];
    return (
      <section className="Rosette-hero">
        <div className="Rosette-heroArt">
          {ribbon('#ef6b80', 110)}
          <div>
            <span className="Rosette-pill">{t(`kind.${contest.kind()}`)}</span>
            <h1>{discussion ? <Link href={app.route.discussion(discussion)}>{discussion.title()}</Link> : tx('page.title')}</h1>
          </div>
        </div>
        <div className="Rosette-heroBody">
          {theme ? (
            <div className="Rosette-theme">{t('hero.theme', { theme: <b>{theme}</b> })}</div>
          ) : contest.kind() === 'jam' && !atLeast(contest, 'submissions') ? (
            <div className="Rosette-note">{t('hero.theme_secret')}</div>
          ) : null}
          {timeline(contest)}
          <ul className="Rosette-facts">
            <li>{t('hero.entries', { count: contest.entryCount(), n: <b>{contest.entryCount()}</b> })}</li>
            {judges.length ? <li>{t('hero.judges', { names: judges.filter(Boolean).map((u, i) => [i ? ', ' : null, username(u!)]) })}</li> : null}
            {contest.teamSize() > 1 ? <li>{t('hero.teams', { n: <b>{contest.teamSize()}</b> })}</li> : null}
            <li>
              {t('hero.types', {
                types: (
                  <b>
                    {contest
                      .entryTypes()
                      .map((type) => tx(`type.${type}`))
                      .join(', ')}
                  </b>
                ),
              })}
            </li>
          </ul>
          <div>
            <div className="Rosette-note" style={{ marginBottom: '6px' }}>
              {t(`hero.format.${contest.format()}`, { judges: contest.judgeWeight(), community: 100 - contest.judgeWeight() })}{' '}
              {contest.format() !== 'judges' ? t(`hero.style.${contest.communityStyle()}`) : null}
            </div>
            {weights(contest)}
          </div>
        </div>
      </section>
    );
  }

  /** What the viewer can do now, in one band. */
  private panel(contest: Contest): Mithril.Children {
    const phase = contest.phase();
    const mine = contest.mine();
    const myEntries = this.entries.filter((entry) => mine?.entryIds.includes(Number(entry.id())));

    if (phase === 'upcoming' || phase === 'draft') {
      return <div className="Rosette-panel is-plain">{t('panel.opens', { time: remaining(contest.opensAt()) })}</div>;
    }
    if (phase === 'submissions' || phase === 'grace') {
      return (
        <div className="Rosette-panel">
          <div>
            <b>
              {phase === 'grace'
                ? t('panel.grace', { time: remaining(contest.graceEndsAt()) })
                : t('panel.submissions', { time: remaining(contest.submissionsCloseAt()) })}
            </b>
            <div className="Rosette-note">
              {contest.enterRefusal() ? refusal(contest.enterRefusal()) : myEntries.length ? t('panel.entered') : t('panel.enter_help')}
            </div>
          </div>
          {!contest.enterRefusal() && myEntries.length < contest.entriesPerMember() ? (
            <Button className="Button Button--primary" icon="fas fa-plus" onclick={() => openEntry(contest, null, this.refresh)}>
              {t('panel.enter')}
            </Button>
          ) : null}
        </div>
      );
    }
    if (phase === 'judging') return this.judgingPanel(contest);

    return (
      <div className="Rosette-panel is-plain">
        {phase === 'provisional' ? (
          <span className="Rosette-prov">{t('panel.provisional', { time: remaining(contest.finalAt()) })}</span>
        ) : (
          <b>{t('panel.final')}</b>
        )}
      </div>
    );
  }

  private judgingPanel(contest: Contest): Mithril.Children {
    const refused = contest.rateRefusal();
    const mine = contest.mine();
    const others = Math.max(0, contest.entryCount() - (mine?.entryIds.length ?? 0));
    const rated = mine?.rated ?? 0;
    const votes = contest.communityStyle() === 'votes' && !contest.isJudge();

    return (
      <div className="Rosette-panel">
        <div>
          <b>
            {refused
              ? refusal(refused)
              : votes
                ? t('panel.votes_left', { count: mine?.votesLeft ?? 0 })
                : t(contest.isJudge() ? 'panel.judge_progress' : 'panel.rated', { rated, total: others })}
          </b>
          <div className="Rosette-note">{t('panel.judging', { time: remaining(contest.judgingCloseAt()) })}</div>
          {!refused && !votes ? (
            <div className="Rosette-meter" aria-hidden="true">
              <i style={{ width: `${others ? Math.min(100, (rated / others) * 100) : 0}%` }} />
            </div>
          ) : null}
          {!refused && !votes && contest.leastRatedFirst() && !contest.isJudge() ? (
            <div className="Rosette-note">{t('panel.rate_to_be_rated')}</div>
          ) : null}
        </div>
        {!refused && !votes ? (
          <Button className="Button Button--primary" icon="fas fa-star" onclick={() => this.rateNext(contest)}>
            {t('panel.rate_next')}
          </Button>
        ) : null}
      </div>
    );
  }

  /** The organiser's band: settings, the approval queue, fair play, judges' progress. */
  private organiser(contest: Contest): Mithril.Children {
    const pending = contest.pendingCount() ?? 0;
    const progress = contest.judgeProgress() ?? [];
    return (
      <div className="Rosette-panel is-plain">
        <div>
          <b>{t(contest.published() ? 'organiser.title' : 'organiser.draft')}</b>
          {pending ? <div className="Rosette-note">{t('organiser.pending', { count: pending })}</div> : null}
          {progress.length ? (
            <div className="Rosette-note">
              {t('organiser.judges', { list: progress.map((p) => `${p.username} ${p.scored}/${contest.entryCount()}`).join(' · ') })}
            </div>
          ) : null}
        </div>
        <div className="Rosette-actions">
          <Button className="Button" icon="fas fa-sliders" onclick={() => openEditor(contest, this.refresh)}>
            {t('organiser.settings')}
          </Button>
          {atLeast(contest, 'judging') ? (
            <Button className="Button" icon="fas fa-shield-halved" onclick={() => openIntegrity(contest, this.refresh)}>
              {t('organiser.fair_play')}
            </Button>
          ) : null}
          {!contest.published() ? (
            <Button className="Button Button--primary" icon="fas fa-paper-plane" onclick={() => this.publish(contest)}>
              {t('organiser.publish')}
            </Button>
          ) : null}
        </div>
      </div>
    );
  }

  private grid(contest: Contest): Mithril.Children {
    if (this.loading && !this.entries.length) return <LoadingIndicator />;
    if (!this.entries.length) return <p className="Rosette-empty">{t(atLeast(contest, 'submissions') ? 'entries.none' : 'entries.not_yet')}</p>;

    return [
      contest.hideEntrants() && !atLeast(contest, 'provisional') ? <p className="Rosette-note">{t('entries.hidden')}</p> : null,
      <div className="Rosette-grid">
        {this.entries.map((entry) => (
          <EntryCard key={entry.id()} entry={entry} contest={contest} onchange={this.refresh} />
        ))}
      </div>,
      this.more ? (
        <div className="Rosette-actions" style={{ justifyContent: 'center', marginTop: '16px' }}>
          <Button className="Button" loading={this.loading} onclick={() => this.loadEntries(this.entries.length)}>
            {t('entries.more')}
          </Button>
        </div>
      ) : null,
    ];
  }

  private rateNext(contest: Contest): void {
    app
      .request<{ entryId: number | null }>({ method: 'GET', url: `${app.forum.attribute('apiUrl')}/rosette-contests/${contest.id()}/next` })
      .then(({ entryId }) => {
        if (!entryId) {
          app.alerts.show({ type: 'success' }, tx('panel.all_rated'));
          return;
        }
        return app.store
          .find<Entry>('rosette-entries', String(entryId))
          .then((entry) => openRate(entry, contest, this.refresh, () => this.rateNext(contest)));
      })
      .catch(() => {
        /* app.request already showed the alert */
      });
  }

  private publish(contest: Contest): void {
    contest
      .save({ published: true })
      .then(() => {
        app.alerts.show({ type: 'success' }, tx('organiser.published'));
        this.refresh();
      })
      .catch(() => {
        /* the validation alert says what is missing */
      });
  }
}
