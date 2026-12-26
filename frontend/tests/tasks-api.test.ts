import { describe, expect, it, vi } from 'vitest';
import { fetchTasks } from '../src/api/admin';
import type { ApiClient } from '../src/api/client';

const task = {
  name: 'backup',
  last_started_at: '2027-03-14T02:00:00Z',
  last_success_at: null,
  last_failure_at: '2027-03-14T02:00:05Z',
  last_error: 'Ordner fehlt',
};
const overview = { cron: { last_run_at: '2027-03-14T02:00:00Z', stale: false }, tasks: [task] };

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

describe('Aufgaben-Schnittstelle', () => {
  it('liest den Stand der geplanten Aufgaben', async () => {
    const api = client(overview);

    await expect(fetchTasks(api)).resolves.toEqual(overview);
    expect(api.request).toHaveBeenCalledWith('GET', '/admin/tasks');
  });

  it('akzeptiert einen Cron, der nie lief', async () => {
    const never = { cron: { last_run_at: null, stale: true }, tasks: [] };

    await expect(fetchTasks(client(never))).resolves.toEqual(never);
  });

  it.each([
    null,
    {},
    { cron: null, tasks: [] },
    { cron: { last_run_at: 5, stale: false }, tasks: [] },
    { cron: { last_run_at: null, stale: 'ja' }, tasks: [] },
    { cron: overview.cron, tasks: {} },
    { cron: overview.cron, tasks: [null] },
    { cron: overview.cron, tasks: [{ ...task, name: 3 }] },
    { cron: overview.cron, tasks: [{ ...task, last_error: 1 }] },
    { cron: overview.cron, tasks: [{ ...task, last_success_at: false }] },
  ])('lehnt unerwartete Antwort ab: %j', async (body) => {
    await expect(fetchTasks(client(body))).rejects.toMatchObject({ code: 'unexpected_response' });
  });
});
