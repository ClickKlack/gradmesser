/**
 * Alle Texte der Oberfläche. Schlüssel englisch, Texte deutsch (CLAUDE.md, Kapitel 2).
 */
export const de = {
  appName: 'Gradmesser',
  appSubtitle: 'Temperaturen seit 1979',
  homeUnderConstruction: 'Hier entsteht die Erfassung der Ablesungen.',
  versionLine: 'Version {version} vom {date}',
  serverUnreachable: 'Der Server ist gerade nicht erreichbar. Bitte später noch einmal öffnen.',
} as const;

export type TextKey = keyof typeof de;
