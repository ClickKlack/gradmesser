import type { ReadingField } from './history';
import { api, type DownloadedFile, type FileClient } from './client';
import type { ExportTable } from '../export/table-export';

/** Filter der Datenexporte (SPEC 8): ganze Jahre und die gewählten Messgrößen. */
export interface ExportFilter {
  from: number;
  to: number;
  fields: ReadingField[];
}

function query(filter: ExportFilter): string {
  return new URLSearchParams({
    from: String(filter.from),
    to: String(filter.to),
    fields: filter.fields.join(','),
  }).toString();
}

export function downloadCsv(
  filter: ExportFilter,
  client: FileClient = api,
): Promise<DownloadedFile> {
  return client.download('GET', `/export/csv?${query(filter)}`);
}

export function downloadList(
  filter: ExportFilter,
  client: FileClient = api,
): Promise<DownloadedFile> {
  return client.download('GET', `/export/xlsx?${query(filter)}`);
}

/** Vollständige Daten für Umzug und Sicherung, nur für den Admin. */
export function downloadAllData(client: FileClient = api): Promise<DownloadedFile> {
  return client.download('GET', '/export/json');
}

export function downloadTables(
  title: string,
  fileName: string,
  tables: ExportTable[],
  source: string | null = null,
  client: FileClient = api,
): Promise<DownloadedFile> {
  return client.download('POST', '/export/table', {
    title,
    file_name: fileName,
    tables,
    ...(source === null ? {} : { source }),
  });
}
