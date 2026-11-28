import app from 'flarum/forum/app';
import Modal, { type IInternalModalAttrs } from 'flarum/common/components/Modal';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import type Contest from '../models/Contest';
import type Mithril from 'mithril';
import { t, tx } from '../util';

interface Attrs extends IInternalModalAttrs {
  contest: Contest;
  onchange: () => void;
}

interface Flagged {
  entryId: number;
  title: string;
  raters: { userId: number; username: string; reasons: string[]; voided: boolean; at: string }[];
}

/**
 * Staff only: ratings and votes worth a second look, and why. Nothing is removed automatically; staff
 * void or restore one person's rating of one entry, and each change is audited.
 */
export default class IntegrityModal extends Modal<Attrs> {
  private flagged: Flagged[] | null = null;
  private busy = '';

  oninit(vnode: Mithril.Vnode<Attrs, this>) {
    super.oninit(vnode);
    this.load();
  }

  className() {
    return 'RosetteIntegrityModal';
  }

  title() {
    return t('fair_play.title');
  }

  content() {
    if (this.flagged === null)
      return (
        <div className="Modal-body">
          <LoadingIndicator />
        </div>
      );
    return (
      <div className="Modal-body Rosette">
        <p className="Rosette-note">{t('fair_play.help')}</p>
        {this.flagged.length === 0 ? <p className="Rosette-empty">{t('fair_play.none')}</p> : null}
        {this.flagged.map((entry) => (
          <section>
            <h3>{entry.title}</h3>
            <ul className="Rosette-flags">
              {entry.raters.map((rater) => (
                <li>
                  <b>{rater.username}</b> · {rater.reasons.map((reason) => tx(`fair_play.reason.${reason}`)).join(', ')}{' '}
                  <Button
                    className={'Button Button--text' + (rater.voided ? '' : ' Button--danger')}
                    loading={this.busy === `${entry.entryId}:${rater.userId}`}
                    onclick={() => this.void(entry.entryId, rater.userId, rater.voided)}
                  >
                    {t(rater.voided ? 'fair_play.restore' : 'fair_play.void')}
                  </Button>
                </li>
              ))}
            </ul>
          </section>
        ))}
      </div>
    );
  }

  private load(): void {
    app
      .request<{ entries: Flagged[] }>({
        method: 'GET',
        url: `${app.forum.attribute('apiUrl')}/rosette-contests/${this.attrs.contest.id()}/integrity`,
      })
      .then((r) => {
        this.flagged = r.entries;
        m.redraw();
      })
      .catch(() => {
        this.flagged = [];
        m.redraw();
      });
  }

  private void(entryId: number, userId: number, restore: boolean): void {
    this.busy = `${entryId}:${userId}`;
    app
      .request({ method: 'POST', url: `${app.forum.attribute('apiUrl')}/rosette-entries/${entryId}/void`, body: { userId, restore } })
      .then(() => {
        this.attrs.onchange();
        this.load();
      })
      .catch(() => {
        /* app.request already showed the alert */
      })
      .finally(() => {
        this.busy = '';
        m.redraw();
      });
  }
}
