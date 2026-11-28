import type PageStructureComponent from 'flarum/forum/components/PageStructure';
import type IndexSidebarComponent from 'flarum/forum/components/IndexSidebar';
import injectStyles from './styles';

/** Core components the pages build on: they live in core's lazy chunks, so they are imported when first needed. */
export let PageStructure: typeof PageStructureComponent;
export let IndexSidebar: typeof IndexSidebarComponent;

export async function loadCore(): Promise<void> {
  injectStyles();
  if (PageStructure && IndexSidebar) return;
  const [structure, sidebar] = await Promise.all([import('flarum/forum/components/PageStructure'), import('flarum/forum/components/IndexSidebar')]);
  PageStructure = structure.default;
  IndexSidebar = sidebar.default;
}
