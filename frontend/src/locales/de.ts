/**
 * Alle Texte der Oberfläche. Schlüssel englisch, Texte deutsch (CLAUDE.md, Kapitel 2).
 */
export const de = {
  appName: 'Gradmesser',
  appSubtitle: 'Temperaturen seit 1979',
  homeUnderConstruction: 'Hier entsteht die Erfassung der Ablesungen.',
  versionLine: 'Version {version} vom {date}',
  serverUnreachable: 'Der Server ist gerade nicht erreichbar. Bitte später noch einmal öffnen.',
  back: 'Zurück',
  settingsTitle: 'Einstellungen',
  aboutTitle: 'Über Gradmesser',
  aboutLoading: 'Wird geladen …',
  aboutUnavailable: 'Die Angaben zu Gradmesser lassen sich gerade nicht laden.',
  aboutWhatHeading: 'Was ist das?',
  aboutWhatText:
    'Gradmesser sammelt Temperaturen, die seit 1979 an festen Tagen von Hand abgelesen werden: sechsmal im Monat, immer der aktuelle, der tiefste und der höchste Wert. Die App ersetzt den Zettel und macht die Reihe über alle Jahre vergleichbar.',
  aboutMadeWith: 'Made with ❤️ für Papa.',
  aboutNewsHeading: 'Was ist neu?',
  aboutSourcesHeading: 'Quellen',
  aboutSourceReadings: 'Messwerte',
  aboutSourceReadingsText: 'eigene Ablesungen seit 1979',
  aboutSourceComparison: 'Vergleichswerte',
  aboutSourceComparisonText: 'Deutscher Wetterdienst, Climate Data Center, Daten bearbeitet',
  aboutSourceComparisonDwd: 'Deutscher Wetterdienst',
  aboutSourceComparisonLicense: 'Lizenz CC BY 4.0',
  aboutSourceFont: 'Schrift',
  aboutSourceFontText: 'Source Sans 3, SIL Open Font License',
  aboutSourceIcon: 'App-Symbol',
  aboutSourceIconText: 'eigene Gestaltung',
  aboutSourceSoftware: 'Software',
  aboutSoftwareServer: 'Auf dem Server',
  aboutSoftwareBrowser: 'Im Browser',
  aboutSourceCodeHeading: 'Quellcode',
  aboutSourceCodeLink: 'Quellcode von Version {version} ansehen',
} as const;

export type TextKey = keyof typeof de;
