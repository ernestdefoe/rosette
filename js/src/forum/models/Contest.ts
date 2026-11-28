import Model from 'flarum/common/Model';
import type Discussion from 'flarum/common/models/Discussion';
import type User from 'flarum/common/models/User';
import type Criterion from './Criterion';

export type Phase = 'draft' | 'upcoming' | 'submissions' | 'grace' | 'judging' | 'provisional' | 'final';
export type EntryType = 'discussion' | 'link' | 'file' | 'build';

/** A contest, as Api\ContestResource serializes it for the person looking. */
export default class Contest extends Model {
  kind = Model.attribute<'contest' | 'jam'>('kind');
  published = Model.attribute<boolean>('published');
  theme = Model.attribute<string | null | undefined>('theme');
  phase = Model.attribute<Phase>('phase');
  opensAt = Model.attribute<Date, string>('opensAt', Model.transformDate);
  submissionsCloseAt = Model.attribute<Date, string>('submissionsCloseAt', Model.transformDate);
  graceMinutes = Model.attribute<number>('graceMinutes');
  graceEndsAt = Model.attribute<Date, string>('graceEndsAt', Model.transformDate);
  judgingCloseAt = Model.attribute<Date, string>('judgingCloseAt', Model.transformDate);
  provisionalHours = Model.attribute<number>('provisionalHours');
  finalAt = Model.attribute<Date, string>('finalAt', Model.transformDate);
  resultsAt = Model.attribute<string | null>('resultsAt');
  isFinal = Model.attribute<boolean>('isFinal');

  entryTypes = Model.attribute<EntryType[]>('entryTypes');
  teamSize = Model.attribute<number>('teamSize');
  entriesPerMember = Model.attribute<number>('entriesPerMember');
  linkHosts = Model.attribute<string | null>('linkHosts');
  entryTagId = Model.attribute<number | null>('entryTagId');
  fileMaxMb = Model.attribute<number>('fileMaxMb');
  moderateEntries = Model.attribute<boolean>('moderateEntries');

  format = Model.attribute<'judges' | 'community' | 'mixed'>('format');
  communityStyle = Model.attribute<'ratings' | 'votes'>('communityStyle');
  votesPerMember = Model.attribute<number>('votesPerMember');
  judgeWeight = Model.attribute<number>('judgeWeight');
  scale = Model.attribute<5 | 10>('scale');
  normalize = Model.attribute<boolean>('normalize');
  minRatings = Model.attribute<number>('minRatings');
  trimOutliers = Model.attribute<boolean>('trimOutliers');
  categoryAwards = Model.attribute<boolean>('categoryAwards');

  hideEntrants = Model.attribute<boolean>('hideEntrants');
  requireOpen = Model.attribute<boolean>('requireOpen');
  leastRatedFirst = Model.attribute<boolean>('leastRatedFirst');
  liveCounts = Model.attribute<boolean>('liveCounts');
  voterMinDays = Model.attribute<number>('voterMinDays');
  voterMinPosts = Model.attribute<number>('voterMinPosts');
  voterMinTrust = Model.attribute<number | null>('voterMinTrust');
  enterGroupIds = Model.attribute<number[]>('enterGroupIds');
  voteGroupIds = Model.attribute<number[]>('voteGroupIds');
  rewardBadgeId = Model.attribute<number | null>('rewardBadgeId');
  rewardPoints = Model.attribute<number[]>('rewardPoints');
  entryCount = Model.attribute<number>('entryCount');
  createdAt = Model.attribute<Date, string>('createdAt', Model.transformDate);

  canEdit = Model.attribute<boolean | undefined>('canEdit');
  enterRefusal = Model.attribute<string | null | undefined>('enterRefusal');
  rateRefusal = Model.attribute<string | null | undefined>('rateRefusal');
  isJudge = Model.attribute<boolean | undefined>('isJudge');
  mine = Model.attribute<{ entryIds: number[]; invites: number[]; rated: number; votesLeft: number } | undefined>('mine');
  pendingCount = Model.attribute<number | undefined>('pendingCount');
  judgeProgress = Model.attribute<{ userId: number; username: string; scored: number }[] | undefined>('judgeProgress');

  discussion = Model.hasOne<Discussion>('discussion');
  user = Model.hasOne<User | null>('user');
  criteria = Model.hasMany<Criterion>('criteria');
  judges = Model.hasMany<User>('judges');
}
