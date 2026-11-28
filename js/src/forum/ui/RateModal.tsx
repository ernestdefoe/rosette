import app from 'flarum/forum/app';
import type { ApiPayloadSingle } from 'flarum/common/Store';
import FormModal, { type IFormModalAttrs } from 'flarum/common/components/FormModal';
import Button from 'flarum/common/components/Button';
import Stream from 'flarum/common/utils/Stream';
import type Mithril from 'mithril';
import type Contest from '../models/Contest';
import type Entry from '../models/Entry';
import { t, tx } from '../util';
import { cover } from './bits';

interface Attrs extends IFormModalAttrs {
  entry: Entry;
  contest: Contest;
  onchange: () => void;
  onnext?: () => void;
}

/**
 * The rating sheet: open the entry, give every criterion a value, optionally leave the team a note.
 * Judges see the same sheet; their scores are judges' scores.
 */
export default class RateModal extends FormModal<Attrs> {
  private values: Record<string, number> = {};
  private note!: Stream<string>;
  private next = false;

  oninit(vnode: Mithril.Vnode<Attrs, this>) {
    super.oninit(vnode);
    this.values = { ...(this.attrs.entry.myRating() || {}) };
    this.note = Stream(this.attrs.entry.myNote() ?? '');
  }

  className() {
    return 'RosetteRateModal Modal--small';
  }

  title() {
    return this.attrs.entry.title();
  }

  content() {
    const { entry, contest } = this.attrs;
    const criteria = (contest.criteria() || []).filter(Boolean);
    const complete = criteria.every((c) => this.values[String(c!.id())]);

    return (
      <div className="Modal-body Rosette">
        <div style={{ display: 'flex', gap: '12px', alignItems: 'center', marginBottom: '14px' }}>
          <div style={{ width: '96px', flex: 'none', borderRadius: '6px', overflow: 'hidden' }}>{cover(entry)}</div>
          <div className="Rosette-note">{t(`type.${entry.type()}`)}</div>
        </div>
        {this.links(entry)}
        {criteria.map((criterion) =>
          this.criterion(String(criterion!.id()), criterion!.name(), criterion!.description(), criterion!.weight(), contest.scale())
        )}
        <div className="Form-group">
          <label for="rosette-note">{t(contest.isJudge() ? 'rate.note_judge' : 'rate.note')}</label>
          <textarea id="rosette-note" className="FormControl" rows={3} maxlength={1000} bidi={this.note} />
        </div>
        {this.buttons(entry, complete)}
      </div>
    );
  }

  /** Open the entry (recorded: a contest can require it before rating), and its source. */
  private links(entry: Entry): Mithril.Children {
    const target = entry.target();
    if (!target) return null;
    return (
      <div className="Rosette-opened">
        <span>
          {entry.opened() ? '✓ ' : ''}
          <a className="Rosette-link" href={target} target="_blank" rel="noopener noreferrer" onclick={() => this.open()}>
            {t(entry.opened() ? 'rate.opened' : 'rate.open')}
          </a>
        </span>
        {entry.sourceUrl() ? (
          <a className="Rosette-link" href={entry.sourceUrl()!} target="_blank" rel="noopener noreferrer">
            {t('rate.source')}
          </a>
        ) : null}
      </div>
    );
  }

  private buttons(entry: Entry, complete: boolean): Mithril.Children {
    // Block bodies on purpose: an arrow returning false would cancel the submit (Mithril treats it as preventDefault).
    const mark = (next: boolean) => () => {
      this.next = next;
    };
    return (
      <div className="Rosette-actions" style={{ justifyContent: 'flex-end' }}>
        {Object.keys(entry.myRating() || {}).length ? (
          <Button className="Button" onclick={() => this.clear()} disabled={this.loading}>
            {t('rate.clear')}
          </Button>
        ) : null}
        {this.attrs.onnext ? (
          <Button className="Button" type="submit" loading={this.loading && this.next} disabled={!complete} onclick={mark(true)}>
            {t('rate.save_next')}
          </Button>
        ) : null}
        <Button className="Button Button--primary" type="submit" loading={this.loading && !this.next} disabled={!complete} onclick={mark(false)}>
          {t('rate.save')}
        </Button>
      </div>
    );
  }

  private criterion(id: string, name: string, description: string | null, weight: number, scale: number): Mithril.Children {
    const value = this.values[id] ?? 0;
    return (
      <div className="Rosette-crit">
        <b>
          {name} <span className="Rosette-note">{weight}%</span>
        </b>
        <small>{description}</small>
        <div className={'Rosette-stars' + (scale === 10 ? ' is-ten' : '')} role="radiogroup" aria-label={name}>
          {Array.from({ length: scale }, (_, i) => i + 1).map((n) => (
            <button
              type="button"
              role="radio"
              aria-checked={value === n}
              aria-label={tx('rate.value', { n, scale })}
              className={n <= value ? 'on' : ''}
              onclick={() => {
                this.values[id] = n;
              }}
            >
              ★
            </button>
          ))}
        </div>
      </div>
    );
  }

  private open(): void {
    if (this.attrs.entry.opened()) return;
    this.request('POST', '/open');
  }

  private clear(): void {
    this.loading = true;
    this.request('DELETE', '/rating').then(() => {
      this.attrs.onchange();
      this.hide();
    });
  }

  onsubmit(e: SubmitEvent) {
    e.preventDefault();
    this.loading = true;
    this.request('POST', '/rating', { values: this.values, note: this.note() }).then((ok) => {
      if (!ok) return;
      this.attrs.onchange();
      const next = this.next ? this.attrs.onnext : undefined;
      this.hide();
      next?.();
    });
  }

  private request(method: string, path: string, body?: object): Promise<boolean> {
    return app
      .request<ApiPayloadSingle>({ method, url: `${app.forum.attribute('apiUrl')}/rosette-entries/${this.attrs.entry.id()}${path}`, body })
      .then((payload) => {
        app.store.pushPayload(payload);
        return true;
      })
      .catch(() => {
        /* app.request already showed the alert */
        return false;
      })
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }
}
