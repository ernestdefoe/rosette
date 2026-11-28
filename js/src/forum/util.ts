import app from 'flarum/forum/app';

export const EXT = 'ernestdefoe-rosette';

/** A forum string from our locale. */
export const t = (key: string, params: Record<string, unknown> = {}) => app.translator.trans(`${EXT}.forum.${key}`, params);

/** The same, as plain text (for attributes, titles and aria labels). */
export const tx = (key: string, params: Record<string, unknown> = {}): string =>
  app.translator.trans(`${EXT}.forum.${key}`, params, true) as unknown as string;

/** "Contests", or "Challenges" beside Shutter's photo contests. */
export const navLabel = () => t(`nav.${app.forum.attribute<string>('rosetteLabel') === 'challenges' ? 'challenges' : 'contests'}`);

/** The pages, sheets and modals: one lazy chunk, fetched on first use. */
export const ui = () => import('./ui');
