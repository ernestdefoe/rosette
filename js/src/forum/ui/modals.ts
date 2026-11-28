import app from 'flarum/forum/app';
import type Contest from '../models/Contest';
import type Entry from '../models/Entry';
import RateModal from './RateModal';
import EntryModal from './EntryModal';
import EditorModal from './EditorModal';
import IntegrityModal from './IntegrityModal';
import KindModal from './KindModal';

/** Every sheet and form opens through here, so pages and cards don't import each other's modals. */
export function openRate(entry: Entry, contest: Contest, onchange: () => void, onnext?: () => void): void {
  app.modal.show(RateModal, { entry, contest, onchange, onnext });
}

export function openEntry(contest: Contest, entry: Entry | null, onchange: () => void): void {
  app.modal.show(EntryModal, { contest, entry, onchange });
}

export function openEditor(contest: Contest, onchange: () => void): void {
  app.modal.show(EditorModal, { contest, onchange });
}

export function openIntegrity(contest: Contest, onchange: () => void): void {
  app.modal.show(IntegrityModal, { contest, onchange });
}

export function openKindPicker(kind: string | null, onpick: (kind: string | null) => void): void {
  app.modal.show(KindModal, { kind, onpick }, true);
}
