import { onMounted, onUnmounted, ref, type Ref } from 'vue';

/** Ab dieser Breite gilt das Desktop-Layout (SPEC 6.4: unter 1.000 px Handy-Ansicht). */
export const WIDE_QUERY = '(min-width: 62.5rem)';

/** Meldet, ob das Fenster breit genug für Liste und Detail nebeneinander ist. */
export function useWideScreen(): Ref<boolean> {
  const wide = ref(false);
  let media: MediaQueryList | undefined;
  const update = (): void => {
    wide.value = media?.matches ?? false;
  };
  onMounted(() => {
    media = typeof window.matchMedia === 'function' ? window.matchMedia(WIDE_QUERY) : undefined;
    update();
    media?.addEventListener('change', update);
  });
  onUnmounted(() => media?.removeEventListener('change', update));
  return wide;
}
