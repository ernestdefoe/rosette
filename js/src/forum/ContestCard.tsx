import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import LinkButton from 'flarum/common/components/LinkButton';
import Icon from 'flarum/common/components/Icon';
import { t } from './util';

interface Attrs {
  contest: { id: number; kind: string; phase: string };
}

/** Under a contest's first post: what it is, where it stands, and the way in. */
export default class ContestCard extends Component<Attrs> {
  view() {
    const { id, kind, phase } = this.attrs.contest;

    return (
      <div className="RosetteCard">
        <span className="RosetteCard-icon">
          <Icon name="fas fa-award" />
        </span>
        <span className="RosetteCard-text">
          <strong>{t(`kind.${kind === 'jam' ? 'jam' : 'contest'}`)}</strong>
          <span className="RosetteCard-phase">{t(`phase.${phase}`)}</span>
        </span>
        <LinkButton className="Button Button--primary" href={app.route('rosette.contest', { id: String(id) })}>
          {t(phase === 'draft' ? 'card.setup' : 'card.open')}
        </LinkButton>
      </div>
    );
  }
}
