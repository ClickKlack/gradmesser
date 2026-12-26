/** Inhalt von about.json, beim Bauen erzeugt (SPEC 6.5). */
export interface AboutData {
  build: { version: string; build_date: string; commit: string };
  changelog: ChangelogEntry[];
  libraries: { backend: LibraryLicense[]; frontend: LibraryLicense[] };
}

export interface ChangelogEntry {
  version: string;
  date: string;
  items: string[];
}

export interface LibraryLicense {
  name: string;
  version: string;
  license: string;
  text: string;
}
