import app from 'flarum/forum/app';
import Model from 'flarum/common/Model';
import type Discussion from 'flarum/common/models/Discussion';
import type User from 'flarum/common/models/User';
import type Contest from './Contest';
import type { EntryType } from './Contest';
import type EntryMember from './EntryMember';

/** An entry, as Api\EntryResource serializes it for the person looking. */
export default class Entry extends Model {
  type = Model.attribute<EntryType>('type');
  title = Model.attribute<string>('title');
  description = Model.attribute<string | null>('description');
  url = Model.attribute<string | null>('url');
  sourceUrl = Model.attribute<string | null>('sourceUrl');
  discussionId = Model.attribute<number | null>('discussionId');
  uploadId = Model.attribute<number | null>('uploadId');
  buildId = Model.attribute<number | null>('buildId');
  file = Model.attribute<{ name: string; url: string; size: number; type: string } | null>('file');
  build = Model.attribute<{ title: string; url: string; cover: string | null; stage: string } | null>('build');
  coverUrl = Model.attribute<string | null>('coverUrl');
  late = Model.attribute<boolean>('late');
  approved = Model.attribute<boolean>('approved');
  disqualified = Model.attribute<boolean>('disqualified');
  disqualifyReason = Model.attribute<string | null | undefined>('disqualifyReason');
  mention = Model.attribute<string | null>('mention');
  createdAt = Model.attribute<Date, string>('createdAt', Model.transformDate);

  placement = Model.attribute<number | null | undefined>('placement');
  score = Model.attribute<number | null | undefined>('score');
  judgeScore = Model.attribute<number | null | undefined>('judgeScore');
  communityScore = Model.attribute<number | null | undefined>('communityScore');
  raterCount = Model.attribute<number | undefined>('raterCount');
  criterionScores = Model.attribute<Record<string, number> | undefined>('criterionScores');
  awards = Model.attribute<number[] | undefined>('awards');
  notes = Model.attribute<{ body: string; judge: boolean; name: string | null }[] | undefined>('notes');

  myRating = Model.attribute<Record<string, number>>('myRating');
  myNote = Model.attribute<string | null>('myNote');
  myVote = Model.attribute<boolean>('myVote');
  opened = Model.attribute<boolean>('opened');
  isMine = Model.attribute<boolean>('isMine');
  rateRefusal = Model.attribute<string | null>('rateRefusal');
  canEdit = Model.attribute<boolean>('canEdit');
  canModerate = Model.attribute<boolean>('canModerate');

  contest = Model.hasOne<Contest>('contest');
  user = Model.hasOne<User | null>('user');
  members = Model.hasMany<EntryMember>('members');
  discussion = Model.hasOne<Discussion | null>('discussion');

  /** Where "Open" goes: the link, the file, the build or the discussion. */
  target(): string | null {
    switch (this.type()) {
      case 'link':
        return this.url();
      case 'file':
        return this.file()?.url ?? null;
      case 'build':
        return this.build()?.url ?? null;
      default: {
        const id = this.discussionId();
        return id ? app.route('discussion', { id: String(id) }) : null;
      }
    }
  }
}
