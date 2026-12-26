import { t } from './i18n';

/**
 * Vorschlag für den Namen eines neuen Geräts (SPEC 11: „Handy“ oder „Computer“).
 * Später in „Meine Geräte“ änderbar.
 */
export function detectDeviceLabel(userAgent: string): string {
  return /Android|iPhone|iPad|iPod|Mobile/i.test(userAgent)
    ? t('deviceLabelPhone')
    : t('deviceLabelComputer');
}
