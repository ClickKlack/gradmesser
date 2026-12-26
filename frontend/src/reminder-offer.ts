/**
 * Einmaliges Angebot „Erinnerung einschalten“ auf der Startseite (SPEC 5.7):
 * nach der Kopplung und wenn eine Anmeldung abgelaufen ist.
 */
const KEY = 'gradmesser-reminder-offer';

export function offerReminder(storage: Storage = localStorage): void {
  storage.setItem(KEY, '1');
}

export function reminderOffered(storage: Storage = localStorage): boolean {
  return storage.getItem(KEY) === '1';
}

export function dismissReminderOffer(storage: Storage = localStorage): void {
  storage.removeItem(KEY);
}
