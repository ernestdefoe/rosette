import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import Button from 'flarum/common/components/Button';
import Link from 'flarum/common/components/Link';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import type Mithril from 'mithril';
import type Contest from '../models/Contest';
import { navLabel, t, tx } from '../util';
import { IndexSidebar, PageStructure } from './core';
import { atLeast, remaining, ribbon } from './bits';

/** `/rosette`: running contests first, then results, then drafts (only their organisers see those). */
export default class ContestsPage extends Page {
  private contests: Contest[] = [];
  private loading = true;
  private more = false;

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);
    app.setTitle(String(navLabel()));
    this.bodyClass = 'RosettePage-body';
    this.load(0);
  }

  load(offset: number): void {
    this.loading = true;
    app.store
      .find<Contest[]>('rosette-contests', { page: { offset, limit: 20 } })
      .then((contests) => {
        this.contests = offset ? [...this.contests, ...contests] : [...contests];
        this.more = !!contests.payload?.links?.next;
      })
      .catch(() => {
        /* app.request already showed the alert */
      })
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }

  view() {
    const groups: [string, Contest[]][] = [
      ['running', this.contests.filter((c) => c.published() && !atLeast(c, 'provisional'))],
      ['results', this.contests.filter((c) => atLeast(c, 'provisional'))],
      ['drafts', this.contests.filter((c) => !c.published())],
    ];
    return (
      <PageStructure className="RosettePage" sidebar={() => <IndexSidebar />}>
        <div className="Rosette">
          <header className="Rosette-actions" style={{ justifyContent: 'space-between', marginBottom: '16px' }}>
            <h1 style={{ margin: 0 }}>{navLabel()}</h1>
            {app.forum.attribute('rosetteCanRun') ? (
              <Button className="Button Button--primary" icon="fas fa-plus" onclick={() => this.start()}>
                {t('list.new')}
              </Button>
            ) : null}
          </header>
          {groups.map(([key, list]) =>
            list.length ? (
              <section style={{ marginBottom: '22px' }}>
                <h2>{t(`list.${key}`)}</h2>
                <div className="Rosette-list">{list.map((c) => this.row(c))}</div>
              </section>
            ) : null
          )}
          {this.loading ? <LoadingIndicator /> : !this.contests.length ? <p className="Rosette-empty">{t('list.empty')}</p> : null}
          {this.more && !this.loading ? (
            <Button className="Button" onclick={() => this.load(this.contests.length)}>
              {t('entries.more')}
            </Button>
          ) : null}
        </div>
      </PageStructure>
    );
  }

  private row(contest: Contest): Mithril.Children {
    const phase = contest.phase();
    const when =
      phase === 'upcoming'
        ? tx('list.opens', { time: remaining(contest.opensAt()) })
        : phase === 'submissions' || phase === 'grace'
          ? tx('list.closes', { time: remaining(contest.submissionsCloseAt()) })
          : phase === 'judging'
            ? tx('list.judging', { time: remaining(contest.judgingCloseAt()) })
            : tx(`phase.${phase}`);
    return (
      <Link className="Rosette-row" href={app.route('rosette.contest', { id: contest.id() })}>
        {ribbon(atLeast(contest, 'provisional') ? '#d4a21a' : '#c8324b', 44, false)}
        <div style={{ flex: '1' }}>
          <h3>{(contest.discussion() || null)?.title() ?? tx('page.title')}</h3>
          <div className="Rosette-who">
            <span className="Rosette-pill">{t(`kind.${contest.kind()}`)}</span>
            <span>{when}</span>
            <span>· {t('hero.entries', { count: contest.entryCount(), n: contest.entryCount() })}</span>
          </div>
        </div>
      </Link>
    );
  }

  /** A contest starts as a discussion: open the composer with the contest switched on. */
  private start(): void {
    app.composer
      .load(() => import('flarum/forum/components/DiscussionComposer'), { user: app.session.user })
      .then(() => {
        (app.composer as any).body.attrs.rosetteContest = { kind: 'contest' };
        app.composer.show();
      });
  }
}
