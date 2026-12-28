import { describe, expect, it, vi } from 'vitest';
import type { FileClient } from '../src/api/client';
import { downloadAllData, downloadCsv, downloadList, downloadTables } from '../src/api/export';

function client() {
  const file = { blob: new Blob(['x']), fileName: 'f' };
  const download = vi.fn<FileClient['download']>().mockResolvedValue(file);
  return { client: { download }, download, file };
}

describe('Export-Schnittstelle', () => {
  const filter = { from: 2000, to: 2026, fields: ['current', 'max'] as const };

  it('lädt CSV und Excel-Liste mit Filter', async () => {
    const { client: fake, download, file } = client();

    await expect(downloadCsv({ ...filter, fields: [...filter.fields] }, fake)).resolves.toBe(file);
    await downloadList({ ...filter, fields: [...filter.fields] }, fake);

    expect(download).toHaveBeenNthCalledWith(
      1,
      'GET',
      '/export/csv?from=2000&to=2026&fields=current%2Cmax',
    );
    expect(download).toHaveBeenNthCalledWith(
      2,
      'GET',
      '/export/xlsx?from=2000&to=2026&fields=current%2Cmax',
    );
  });

  it('lädt alle Daten als JSON', async () => {
    const { client: fake, download } = client();

    await downloadAllData(fake);

    expect(download).toHaveBeenCalledWith('GET', '/export/json');
  });

  it('schickt die Tabellen der Ansicht', async () => {
    const { client: fake, download } = client();
    const tables = [
      { name: 'Rekorde', header_rows: 1, rows: [['Rang'], [{ scaled: 1, decimals: 0 }]] },
    ];

    await downloadTables('Rekorde', 'Rekorde', tables, null, fake);

    expect(download).toHaveBeenCalledWith('POST', '/export/table', {
      title: 'Rekorde',
      file_name: 'Rekorde',
      tables,
    });
  });

  it('schickt eine Quelle mit, wenn die Ansicht eine nennt', async () => {
    const { client: fake, download } = client();

    await downloadTables('Monat', 'Monat', [], 'Quelle: DWD', fake);

    expect(download).toHaveBeenCalledWith('POST', '/export/table', {
      title: 'Monat',
      file_name: 'Monat',
      tables: [],
      source: 'Quelle: DWD',
    });
  });
});
