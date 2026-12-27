import { beforeEach, describe, expect, it } from 'vitest';
import { dismissReminderOffer, offerReminder, reminderOffered } from '../src/reminder-offer';

describe('Angebot der Erinnerung', () => {
  beforeEach(() => localStorage.clear());

  it('merkt sich das Angebot bis zur Antwort', () => {
    expect(reminderOffered()).toBe(false);
    offerReminder();
    expect(reminderOffered()).toBe(true);
    dismissReminderOffer();
    expect(reminderOffered()).toBe(false);
  });
});
