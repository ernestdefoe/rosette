/**
 * Which extensions are enabled, read from the `flarum` global at runtime, so the bundle is the same whether
 * an optional extension exists or not, and nothing calls an extension's API while it is off.
 */
interface FlarumRuntime {
  extensions: Record<string, unknown>;
}

const runtime = (): FlarumRuntime | undefined => (globalThis as unknown as { flarum?: FlarumRuntime }).flarum;

export const has = (extension: string): boolean => extension in (runtime()?.extensions ?? {});
