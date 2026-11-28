import app from 'flarum/forum/app';
import type { ApiPayloadSingle } from 'flarum/common/Store';
import FormModal, { type IFormModalAttrs } from 'flarum/common/components/FormModal';
import Button from 'flarum/common/components/Button';
import Stream from 'flarum/common/utils/Stream';
import username from 'flarum/common/helpers/username';
import type Discussion from 'flarum/common/models/Discussion';
import type User from 'flarum/common/models/User';
import type Mithril from 'mithril';
import type Contest from '../models/Contest';
import type { EntryType } from '../models/Contest';
import type Entry from '../models/Entry';
import type EntryMember from '../models/EntryMember';
import { t, tx } from '../util';
import UserPicker from './UserPicker';
import { has } from '../../common/runtime';

interface Attrs extends IFormModalAttrs {
  contest: Contest;
  entry: Entry | null;
  onchange: () => void;
}

interface Option {
  id: string;
  label: string;
}

/** Entering a contest, or editing your entry while entries are open: what it is, a picture, the team. */
export default class EntryModal extends FormModal<Attrs> {
  private type!: Stream<EntryType>;
  private name!: Stream<string>;
  private description!: Stream<string>;
  private url!: Stream<string>;
  private sourceUrl!: Stream<string>;
  private target!: Stream<string>;
  private fileName = '';
  private cover: File | null = null;
  private options: Option[] | null = null;
  private uploading = false;

  oninit(vnode: Mithril.Vnode<Attrs, this>) {
    super.oninit(vnode);
    const entry = this.attrs.entry;
    this.type = Stream<EntryType>(entry?.type() ?? this.attrs.contest.entryTypes()[0] ?? 'link');
    this.name = Stream(entry?.title() ?? '');
    this.description = Stream(entry?.description() ?? '');
    this.url = Stream(entry?.url() ?? '');
    this.sourceUrl = Stream(entry?.sourceUrl() ?? '');
    this.target = Stream(String(entry?.discussionId() ?? entry?.uploadId() ?? entry?.buildId() ?? ''));
    this.fileName = entry?.file()?.name ?? '';
    this.loadOptions();
  }

  className() {
    return 'RosetteEntryModal';
  }

  title() {
    return t(this.attrs.entry ? 'entry_form.edit_title' : 'entry_form.title');
  }

  content() {
    return (
      <div className="Modal-body Rosette RosetteForm">
        {this.typePicker()}
        {this.targetField()}
        <div className="Form-group">
          <label for="rosette-title">{t('entry_form.name')}</label>
          <input id="rosette-title" className="FormControl" maxlength={100} required bidi={this.name} />
        </div>
        <div className="Form-group">
          <label for="rosette-description">{t('entry_form.description')}</label>
          <textarea id="rosette-description" className="FormControl" rows={3} maxlength={500} bidi={this.description} />
        </div>
        <div className="Form-group">
          <label for="rosette-cover">{t('entry_form.cover')}</label>
          <input
            id="rosette-cover"
            className="FormControl"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            onchange={(e: Event) => (this.cover = (e.target as HTMLInputElement).files?.[0] ?? null)}
          />
          <p className="helpText">{t('entry_form.cover_help')}</p>
        </div>
        {this.attrs.entry && this.attrs.contest.teamSize() > 1 ? this.team(this.attrs.entry) : null}
        {this.actions()}
      </div>
    );
  }

  /** Which kind of entry, when the contest takes more than one (fixed once entered). */
  private typePicker(): Mithril.Children {
    const types = this.attrs.contest.entryTypes();
    if (types.length < 2) return null;
    return (
      <div className="Form-group">
        <label>{t('entry_form.type')}</label>
        <div className="Rosette-seg" role="radiogroup">
          {types.map((type) => (
            <Button
              className={'Button' + (this.type() === type ? ' active' : '')}
              role="radio"
              aria-checked={this.type() === type}
              disabled={!!this.attrs.entry}
              onclick={() => this.switchType(type)}
            >
              {t(`type.${type}`)}
            </Button>
          ))}
        </div>
      </div>
    );
  }

  private actions(): Mithril.Children {
    return (
      <div className="Rosette-actions" style={{ justifyContent: 'space-between' }}>
        {this.attrs.entry ? (
          <Button className="Button Button--danger" onclick={() => this.withdraw()} disabled={this.loading}>
            {t('entry_form.withdraw')}
          </Button>
        ) : (
          <span />
        )}
        <Button className="Button Button--primary" type="submit" loading={this.loading} disabled={this.uploading}>
          {t(this.attrs.entry ? 'entry_form.save' : 'entry_form.submit')}
        </Button>
      </div>
    );
  }

  private targetField(): Mithril.Children {
    switch (this.type()) {
      case 'link':
        return this.linkFields();
      case 'file':
        return (
          <div className="Form-group">
            <label for="rosette-file">{t('entry_form.file')}</label>
            <input
              id="rosette-file"
              className="FormControl"
              type="file"
              onchange={(e: Event) => this.upload((e.target as HTMLInputElement).files?.[0] ?? null)}
            />
            <p className="helpText">
              {this.uploading
                ? t('entry_form.uploading')
                : this.fileName
                  ? t('entry_form.file_chosen', { name: this.fileName })
                  : t('entry_form.file_help', { mb: this.attrs.contest.fileMaxMb() })}
            </p>
          </div>
        );
      default:
        return (
          <div className="Form-group">
            <label for="rosette-target">{t(`entry_form.${this.type()}`)}</label>
            <select
              id="rosette-target"
              className="FormControl"
              required
              value={this.target()}
              onchange={(e: Event) => this.target((e.target as HTMLSelectElement).value)}
            >
              <option value="">
                {this.options === null
                  ? tx('entry_form.loading')
                  : this.options.length
                    ? tx('entry_form.choose')
                    : tx(`entry_form.none_${this.type()}`)}
              </option>
              {(this.options ?? []).map((option) => (
                <option value={option.id}>{option.label}</option>
              ))}
            </select>
          </div>
        );
    }
  }

  private linkFields(): Mithril.Children {
    return [
      <div className="Form-group">
        <label for="rosette-url">{t('entry_form.url')}</label>
        <input id="rosette-url" className="FormControl" type="url" inputmode="url" required placeholder="https://" bidi={this.url} />
        {this.attrs.contest.linkHosts() ? <p className="helpText">{t('entry_form.hosts', { hosts: this.attrs.contest.linkHosts() })}</p> : null}
      </div>,
      <div className="Form-group">
        <label for="rosette-source">{t('entry_form.source')}</label>
        <input id="rosette-source" className="FormControl" type="url" inputmode="url" placeholder="https://" bidi={this.sourceUrl} />
      </div>,
    ];
  }

  private team(entry: Entry): Mithril.Children {
    const members = (entry.members() || []).filter(Boolean) as EntryMember[];
    const full = members.length + 1 >= this.attrs.contest.teamSize();
    return (
      <fieldset>
        <legend>{t('entry_form.team', { size: this.attrs.contest.teamSize() })}</legend>
        <div className="Rosette-userPick">
          {members.map((member) => (
            <span className="Rosette-pill">
              {username(member.user())} {member.status() === 'invited' ? `(${tx('entry_form.invited')})` : ''}
              <button
                type="button"
                aria-label={tx('entry_form.remove', { name: (member.user() || null)?.displayName() ?? '' })}
                onclick={() => this.removeMember(member)}
              >
                ×
              </button>
            </span>
          ))}
        </div>
        {full ? (
          <p className="helpText">{t('entry_form.team_full')}</p>
        ) : (
          <UserPicker
            id="rosette-invite"
            placeholder={tx('entry_form.invite')}
            exclude={[String(app.session.user?.id()), ...members.map((member) => String((member.user() || null)?.id()))]}
            onpick={(user: User) => this.invite(entry, user)}
          />
        )}
      </fieldset>
    );
  }

  private switchType(type: EntryType): void {
    this.type(type);
    this.target('');
    this.loadOptions();
  }

  /** The member's own discussions, or their Garage builds (owned and team), for the picker. */
  private loadOptions(): void {
    const user = app.session.user;
    const type = this.type();
    if (!user || (type !== 'discussion' && type !== 'build')) return;
    this.options = null;
    const api = app.forum.attribute<string>('apiUrl');

    if (type === 'build' && !has('ernestdefoe-garage')) {
      this.options = [];
      return;
    }
    const load =
      type === 'discussion'
        ? app.store
            .find<Discussion[]>('discussions', { filter: { author: user.username() }, page: { limit: 50 } })
            .then((list) =>
              list
                .filter((d) => String(d.id()) !== String((this.attrs.contest.discussion() || null)?.id()))
                .map((d) => ({ id: String(d.id()), label: d.title() }))
            )
        : Promise.all(
            ['user', 'team'].map((filter) =>
              app.request<{ data: { id: string; attributes: { title: string } }[] }>({
                method: 'GET',
                url: `${api}/garage-builds`,
                params: { [`filter[${filter}]`]: user.id(), 'page[limit]': 50 },
              })
            )
          ).then((pages) => pages.flatMap((page) => page.data.map((b) => ({ id: b.id, label: b.attributes.title }))));

    load
      .then((options) => {
        this.options = options;
        m.redraw();
      })
      .catch(() => {
        this.options = [];
        m.redraw();
      });
  }

  private upload(file: File | null): void {
    if (!file || !has('fof-upload')) return;
    this.uploading = true;
    const body = new FormData();
    body.append('files[]', file, file.name);
    app
      .request<{ data?: { id: string; attributes?: { baseName?: string } }[] }>({
        method: 'POST',
        url: `${app.forum.attribute('apiUrl')}/fof/upload`,
        serialize: (raw: FormData) => raw,
        body,
      })
      .then((response) => {
        const uploaded = (response.data || [])[0];
        this.target(uploaded?.id ?? '');
        this.fileName = uploaded?.attributes?.baseName ?? file.name;
      })
      .catch(() => {
        /* app.request already showed the alert */
      })
      .finally(() => {
        this.uploading = false;
        m.redraw();
      });
  }

  private attributes(): Record<string, unknown> {
    const type = this.type();
    const id = this.target() ? Number(this.target()) : null;
    return {
      title: this.name(),
      description: this.description(),
      url: type === 'link' ? this.url() : null,
      sourceUrl: type === 'link' ? this.sourceUrl() || null : null,
      discussionId: type === 'discussion' ? id : null,
      uploadId: type === 'file' ? id : null,
      buildId: type === 'build' ? id : null,
    };
  }

  onsubmit(e: SubmitEvent) {
    e.preventDefault();
    this.loading = true;
    const entry = this.attrs.entry ?? app.store.createRecord<Entry>('rosette-entries');
    const attributes = this.attrs.entry
      ? this.attributes()
      : { ...this.attributes(), type: this.type(), relationships: { contest: this.attrs.contest } };

    entry
      .save(attributes)
      .then((saved) => (this.cover ? this.sendCover(saved) : saved))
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

  private sendCover(entry: Entry): Promise<unknown> {
    const body = new FormData();
    body.append('cover', this.cover!);
    return app
      .request<ApiPayloadSingle>({
        method: 'POST',
        url: `${app.forum.attribute('apiUrl')}/rosette-entries/${entry.id()}/cover`,
        serialize: (raw: FormData) => raw,
        body,
      })
      .then((payload) => app.store.pushPayload(payload));
  }

  private invite(entry: Entry, user: User): void {
    app.store
      .createRecord<EntryMember>('rosette-entry-members')
      .save({ relationships: { entry, user } })
      .then(() => app.store.find<Entry>('rosette-entries', entry.id()!, { include: 'members.user' }))
      .then(() => m.redraw())
      .catch(() => {
        /* app.request already showed the alert */
      });
  }

  private removeMember(member: EntryMember): void {
    member
      .delete()
      .then(() => {
        const entry = this.attrs.entry!;
        (entry.data.relationships!.members as { data: { id: string }[] }).data = (
          entry.data.relationships!.members as { data: { id: string }[] }
        ).data.filter((d) => d.id !== member.id());
        m.redraw();
      })
      .catch(() => {
        /* app.request already showed the alert */
      });
  }

  private withdraw(): void {
    if (!window.confirm(tx('entry_form.withdraw_confirm'))) return;
    this.loading = true;
    this.attrs
      .entry!.delete()
      .then(() => {
        this.attrs.onchange();
        this.hide();
      })
      .catch(() => {
        /* app.request already showed the alert */
      })
      .finally(() => {
        this.loading = false;
      });
  }
}
