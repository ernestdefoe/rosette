/*
 * The one lazy chunk: the pages, the sheets, the modals and the styles. One entry on purpose: two chunks
 * sharing a module would make webpack emit a numbered shared chunk that jsDirectory doesn't publish.
 */
import type UserPageComponent from 'flarum/forum/components/UserPage';
import type { IUserPageAttrs } from 'flarum/forum/components/UserPage';
import type Mithril from 'mithril';
import { defaultExport, runtime } from '../../common/runtime';
import UserContests from './UserContests';

export { loadCore } from './core';
export { default as ContestsPage } from './ContestsPage';
export { default as ContestPage } from './ContestPage';
export { openKindPicker } from './modals';

let made: unknown = null;

/** The profile tab: core's UserPage is itself lazy, so the page class is made once it has loaded. */
export async function userContestsPage(): Promise<unknown> {
  if (made) return made;
  const UserPage = defaultExport<typeof UserPageComponent>(await runtime()!.reg.asyncModuleImport('flarum/forum/components/UserPage'));

  made = class UserContestsPage extends UserPage {
    oninit(vnode: Mithril.Vnode<IUserPageAttrs, this>) {
      super.oninit(vnode);
      this.loadUser(m.route.param('username'));
    }

    content() {
      return this.user ? <UserContests key={this.user.id()} user={this.user} /> : null;
    }
  };

  return made;
}
