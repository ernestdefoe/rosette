import Modal, { type IInternalModalAttrs } from 'flarum/common/components/Modal';
import Button from 'flarum/common/components/Button';
import Icon from 'flarum/common/components/Icon';
import { t } from '../util';

interface Attrs extends IInternalModalAttrs {
  kind: string | null;
  onpick: (kind: string | null) => void;
}

/** From the composer: make the new discussion a contest or a game jam (finished on the contest page after posting). */
export default class KindModal extends Modal<Attrs> {
  className() {
    return 'RosetteKindModal Modal--small';
  }

  title() {
    return t('composer.title');
  }

  content() {
    const pick = (kind: string | null) => {
      this.attrs.onpick(kind);
      this.hide();
    };
    return (
      <div className="Modal-body Rosette RosetteForm">
        <p className="Rosette-note">{t('composer.help')}</p>
        <div className="Rosette-kinds">
          {['contest', 'jam'].map((kind) => (
            <Button className={'Button' + (this.attrs.kind === kind ? ' active' : '')} onclick={() => pick(kind)}>
              <b>
                <Icon name={kind === 'jam' ? 'fas fa-gamepad' : 'fas fa-award'} /> {t(`kind.${kind}`)}
              </b>
              <span className="Rosette-note">{t(`composer.${kind}_help`)}</span>
            </Button>
          ))}
        </div>
        {this.attrs.kind ? (
          <Button className="Button Button--link" onclick={() => pick(null)}>
            {t('composer.remove')}
          </Button>
        ) : null}
      </div>
    );
  }
}
