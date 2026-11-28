import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import type User from 'flarum/common/models/User';
import username from 'flarum/common/helpers/username';
import type Mithril from 'mithril';
import { tx } from '../util';

interface Attrs {
  id: string;
  placeholder: string;
  exclude: string[];
  onpick: (user: User) => void;
}

/** A name field that suggests members as you type (judges, team mates). */
export default class UserPicker extends Component<Attrs> {
  private query = '';
  private results: User[] = [];
  private timer: number | undefined;

  view() {
    return (
      <div>
        <input
          id={this.attrs.id}
          className="FormControl"
          type="search"
          autocomplete="off"
          placeholder={this.attrs.placeholder}
          value={this.query}
          oninput={(e: InputEvent) => this.search((e.target as HTMLInputElement).value)}
        />
        {this.results.length ? (
          <div className="Rosette-suggest" role="listbox" aria-label={tx('picker.results')}>
            {this.results.map((user) => (
              <button type="button" role="option" onclick={() => this.pick(user)}>
                {username(user)}
              </button>
            ))}
          </div>
        ) : null}
      </div>
    );
  }

  private search(value: string): void {
    this.query = value;
    window.clearTimeout(this.timer);
    if (value.trim().length < 2) {
      this.results = [];
      return;
    }
    this.timer = window.setTimeout(() => {
      app.store
        .find<User[]>('users', { filter: { q: value.trim() }, page: { limit: 6 } })
        .then((users) => {
          this.results = users.filter((u) => !this.attrs.exclude.includes(String(u.id())));
          m.redraw();
        })
        .catch(() => {
          /* app.request already showed the alert */
        });
    }, 250);
  }

  private pick(user: User): void {
    this.query = '';
    this.results = [];
    this.attrs.onpick(user);
  }
}

export type { Mithril };
