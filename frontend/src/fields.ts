import type { ReadingField } from './api/history';
import type { TextKey } from './locales/de';

/** Spaltenköpfe der drei Messgrößen, überall gleich benannt. */
export const FIELD_KEYS: { [key in ReadingField]: TextKey } = {
  current: 'columnCurrent',
  min: 'columnMin',
  max: 'columnMax',
};
