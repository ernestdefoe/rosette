import Model from 'flarum/common/Model';
import type User from 'flarum/common/models/User';
import type Entry from './Entry';

export default class EntryMember extends Model {
  status = Model.attribute<'invited' | 'accepted'>('status');
  user = Model.hasOne<User>('user');
  entry = Model.hasOne<Entry>('entry');
}
