import Model from 'flarum/common/Model';

export default class Criterion extends Model {
  name = Model.attribute<string>('name');
  description = Model.attribute<string | null>('description');
  weight = Model.attribute<number>('weight');
  position = Model.attribute<number>('position');
}
