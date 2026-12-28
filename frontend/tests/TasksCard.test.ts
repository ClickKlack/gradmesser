import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fetchTasks, type TaskStatus } from '../src/api/admin';
import TasksCard from '../src/components/TasksCard.vue';

vi.mock('../src/api/admin', () => ({ fetchTasks: vi.fn() }));

function task(overrides: Partial<TaskStatus>): TaskStatus {
  return {
    name: 'backup',
    last_started_at: null,
    last_success_at: null,
    last_failure_at: null,
    last_error: null,
    ...overrides,
  };
}

async function render(lastRun: string | null, stale: boolean, tasks: TaskStatus[] = []) {
  vi.mocked(fetchTasks).mockResolvedValue({ cron: { last_run_at: lastRun, stale }, tasks });
  const wrapper = mount(TasksCard);
  await flushPromises();
  return wrapper;
}

describe('TasksCard', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(fetchTasks).mockReset();
  });

  it('zeigt den letzten Cronlauf ohne Warnung', async () => {
    const wrapper = await render('2027-03-14T14:45:00Z', false);

    expect(wrapper.text()).toContain('Letzter Cronlauf: 14.03.2027, 15:45 Uhr');
    expect(wrapper.find('[role="alert"]').exists()).toBe(false);
  });

  it('warnt, wenn der Cron seit zwei Stunden nicht lief', async () => {
    const wrapper = await render('2027-03-14T10:45:00Z', true);

    expect(wrapper.get('[role="alert"]').text()).toContain('seit mehr als zwei Stunden');
    expect(wrapper.text()).toContain('Letzter Cronlauf: 14.03.2027, 11:45 Uhr');
  });

  it('warnt, wenn der Cron nie lief', async () => {
    const wrapper = await render(null, true);

    expect(wrapper.get('[role="alert"]').text()).toContain('noch nie gelaufen');
    expect(wrapper.text()).not.toContain('Letzter Cronlauf');
  });

  it('zeigt je Aufgabe den letzten Erfolg und offene Fehler', async () => {
    const wrapper = await render('2027-03-14T02:00:00Z', false, [
      task({
        name: 'backup',
        last_failure_at: '2027-03-14T02:00:05Z',
        last_error: 'Ordner fehlt',
      }),
      task({
        name: 'cleanup',
        last_success_at: '2027-03-14T02:00:06Z',
        last_failure_at: '2027-03-13T02:00:06Z',
        last_error: null,
      }),
      task({ name: 'future', last_success_at: '2027-03-14T02:00:07Z' }),
      task({ name: 'reminders', last_success_at: '2027-03-13T15:45:00Z' }),
      task({ name: 'report', last_success_at: '2027-03-01T06:00:00Z' }),
      task({ name: 'current_weather', last_success_at: '2027-03-14T01:45:00Z' }),
    ]);

    const rows = wrapper.findAll('[data-test="task"]').map((row) => row.text());
    expect(rows[0]).toContain('Datenbank sichern');
    expect(rows[0]).toContain('Noch nie erfolgreich');
    expect(rows[0]).toContain('Fehler am 14.03.2027, 03:00 Uhr: Ordner fehlt');
    expect(rows[1]).toContain('Aufräumen');
    expect(rows[1]).toContain('Zuletzt erfolgreich: 14.03.2027, 03:00 Uhr');
    // Der Fehler von gestern ist durch den späteren Erfolg erledigt.
    expect(rows[1]).not.toContain('Fehler');
    expect(rows[2]).toContain('future');
    expect(rows[3]).toContain('Erinnerungen senden');
    expect(rows[4]).toContain('Monatsversand');
    expect(rows[5]).toContain('Aktuelles Wetter holen');
  });

  it('zeigt einen Fehler ohne Meldung', async () => {
    const wrapper = await render('2027-03-14T02:00:00Z', false, [
      task({ last_failure_at: '2027-03-14T02:00:05Z' }),
    ]);

    expect(wrapper.get('[data-test="task"] [role="alert"]').text()).toBe(
      'Fehler am 14.03.2027, 03:00 Uhr:',
    );
  });

  it('meldet Verbindungsfehler', async () => {
    vi.mocked(fetchTasks).mockRejectedValue(new Error('offline'));
    const wrapper = mount(TasksCard);
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain('Verbindung');
  });
});
