# Änderungen

Jeder Eintrag beschreibt in Alltagssprache, was sich für die Nutzer ändert. Die Über-Seite zeigt die letzten fünf Einträge.

## 0.12.0 – 2026-12-28

- Im Admin-Bereich lässt sich eine Wetterstation des Deutschen Wetterdienstes eintragen. Ihre Tages- und Stundenwerte holt der Cron jeden Morgen selbst.
- Ein Stichtag, Dieser Monat, Dieses Jahr und Monate über Jahre zeigen auf Wunsch die Werte der Wetterstation zum Vergleich, als gestrichelte Linie und mit dem Unterschied zum eigenen Wert.
- Neue Auswertung „Wetterstation“: eigene Werte und Station je Stichtag nebeneinander, mittlere Unterschiede je Monat und Jahr und die größten Unterschiede seit 1979.
- Die Startseite zeigt das aktuelle Wetter der Station: Temperatur jetzt, Tief und Hoch seit dem letzten Stichtag und das Wetter als Symbol. Am Desktop sind die Kästen der Übersicht neu angeordnet.
- Exporte als Excel und Bild nennen die Quelle, wenn die Seite eine zeigt.

## 0.11.0 – 2026-12-28

- Jedes Deployment holt seine Sicherung der Datenbank zusätzlich auf den eigenen Rechner. So liegt immer eine Kopie außerhalb des Hosters.
- Sicherungen vom Server lassen sich jederzeit auf den eigenen Rechner holen und dort auflisten. Jede Kopie wird vorher auf Vollständigkeit geprüft.

## 0.10.0 – 2026-12-28

- Produktionsdaten lassen sich vom eigenen Rechner aus ansehen: Ablesungen, Verlauf, Aufgaben, Versand, Erinnerungen, Einstellungen und Log, ohne dass sich dabei etwas ändert.
- Fehler in Ablesungen auf dem Server lassen sich gezielt korrigieren: erst prüfen mit Vorher/Nachher, dann nach Freigabe genau so ausführen. Vorher entsteht eine Sicherung, jede Änderung steht im Verlauf, der Admin bekommt eine Mail, und jede Korrektur lässt sich rückgängig machen.
- Die Ausgabe eines Deployments in eine Datei ist wieder vollständig und in der richtigen Reihenfolge.

## 0.9.4 – 2026-12-28

- Lässt sich der Service Worker nicht anmelden oder installieren, steht das jetzt in der Konsole des Browsers, statt still zu scheitern.

## 0.9.3 – 2026-12-28

- Die App lässt sich auf dem Server wieder installieren: Die Icons liegen unter `/app-icons/`, weil Apache `/icons/` selbst belegt.
- Hat das PHP eine SQLite älter als 3.38, bricht die App mit einer klaren Meldung ab; die Umgebungsprüfung zeigt die SQLite-Version.

## 0.9.2 – 2026-12-27

- Ein abgebrochenes Deployment lässt sich mit demselben Stand wiederholen, auch das erste.
- Das Deployment prüft vorher, ob der Server seine Konfiguration lesen kann, und bricht sonst ab, ohne etwas zu ändern.
- Die Umgebungsprüfung verweist für Cronlauf und Testmail auf die Admin-Seite.

## 0.9.1 – 2026-12-27

- Das Ausliefern erkennt den geprüften Stand jetzt auch direkt nach dem Zusammenführen richtig.

## 0.9.0 – 2026-12-27

- Gradmesser lässt sich jetzt auf den eigenen Webspace bringen. Ein Skript prüft vorher alles, sichert die Datenbank und überträgt nur, was sich geändert hat. Notfalls geht es mit einem Befehl zurück zur vorigen Version.
- Während eines Updates zeigt die App unten einen Hinweis. Eintragen geht weiter, die Werte werden danach übertragen. Andere Fehlermeldungen bleiben in dieser Zeit aus, beim Speichern von Einstellungen steht, dass es gleich wieder klappt.

## 0.8.0 – 2026-12-27

- Neue Auswertungen unter „Mehr Auswertungen“: ein Monat über alle Jahre, Jahreszeiten, Jahrzehnte, Trend seit 1979, Vergleich zweier Jahre oder Zeiträume und die Vollständigkeit der Reihe. Am PC zusätzlich Heatmap und Verteilung.
- Was als „üblich“ gilt, lässt sich in den Einstellungen festlegen: der Vergleichszeitraum und ab wie vielen Werten ein Jahr zählt.
- Am PC gibt es links eine feste Leiste mit allen Ansichten. Die Startseite zeigt dort alles auf einen Blick: Jahresverlauf, alle Monate seit 1979, laufenden Monat, Jahresmittel bisher, Rekorde sowie Frost und Hitze.
- Die Knöpfe tragen jetzt ein Symbol vor dem Text. Die Einstellungen oben rechts am Handy sind nur noch ein Symbol.
- Unter „Daten exportieren“ lassen sich alle Werte als CSV-Datei oder als gewohnte Excel-Liste mitnehmen, auch nur für einzelne Jahre oder Werte.
- Unter jeder Auswertung speichert „Als Excel“ die angezeigten Tabellen und „Drucken“ öffnet eine Druckansicht. Jedes Diagramm lässt sich als Bild speichern. Am Handy öffnet sich dafür der Teilen-Dialog.
- In der Verwaltung lassen sich alle Daten für Umzug und Sicherung herunterladen.

## 0.7.0 – 2026-12-27

- Erinnerung per Nachricht aufs Handy: kurz vor der Ablesezeit und noch einmal am Abend, wenn die Werte fehlen. Beide lassen sich einzeln abschalten, Vorlauf und Uhrzeit sind einstellbar.
- Die gewohnte Excel-Liste lässt sich bei den Zahlentabellen herunterladen. Werte, die an einem anderen Tag abgelesen wurden, sind gelb markiert und tragen einen Kommentar, ebenso der 29. Februar.
- Am Anfang jedes Monats kommt die Excel-Liste des Vormonats per Mail, mit Monatsmittel und Vergleich zum Vorjahr. Die Adresse steht in den Einstellungen.
- Die Datenbank wird jede Nacht gesichert, ältere Sicherungen werden aufgeräumt.
- In der Verwaltung zeigt Gradmesser, ob die geplanten Aufgaben laufen, und bietet Testmail, Vorschau und sofortigen Versand der Monatsliste.
- „Richtwert“ heißt jetzt „Richtzeit für die Ablesung“.

## 0.6.0 – 2026-12-26

- Unter „Frühere Werte“ lassen sich alle Ablesungen seit 1979 Monat für Monat ansehen. Jeder Stichtag zeigt seine Werte im Vergleich mit allen Jahren, mit Rang, Rekorden und einem Verlauf über alle Jahre.
- Neue Auswertungen für einen Monat und ein Jahr, mit Diagramm, Tabelle und dem Vergleich mit den üblichen Werten.
- Zahlentabellen wie in Excel: Monate je Jahr, alle Ablesetage und eine Jahresliste. Mit Hervorhebung des wärmsten und kältesten Jahres und Kopieren nach Excel.
- Rekorde: die wärmsten und kältesten Werte, die größte Spanne und die größten Sprünge, gesamt oder für einen Monat.
- Frost und Hitze: Anzahl je Jahr, erster und letzter Frost je Winter und die längsten Folgen.
- Ein einheitlicher Kopf führt von jeder Seite zurück zur Startseite.
- Die Werte der letzten 24 Monate lassen sich auch ohne Internet ansehen.
- Rückfragen bei ungewöhnlichen Werten nennen jetzt den Messwert und den bisherigen Rekord.

## 0.5.0 – 2026-12-26

- Handys werden einmal mit einem Code oder QR-Code gekoppelt und bleiben angemeldet. Unter „Meine Geräte“ lassen sich Geräte sehen und sperren.
- Der Startbildschirm zeigt, ob heute Ablesetag ist, was noch fehlt und wann die nächste Ablesung ansteht.
- Ablesungen werden Schritt für Schritt mit großem Ziffernfeld eingetragen. Bei möglichen Tippfehlern fragt die App nach, danach kommt ein Vergleich mit früheren Jahren.
- Die Uhrzeit für die Ablesung lässt sich in den Einstellungen ändern.
- Eintragen geht auch ohne Internet. Die Werte werden übertragen, sobald wieder Netz da ist.
- Gradmesser lässt sich als App auf den Startbildschirm legen, startet auch ohne Netz und holt neue Versionen von selbst.

## 0.4.0 – 2026-12-26

- Unter Einstellungen gibt es jetzt die Seite „Über Gradmesser“ mit Version, Neuigkeiten, Quellen und allen verwendeten Bibliotheken samt Lizenz.

## 0.3.0 – 2026-12-26

- Alle Ablesungen seit 1979 lassen sich aus der Excel-Liste übernehmen, mit den bekannten Uhrzeiten vom Zettel.

## 0.2.0 – 2026-12-26

- Die App hat jetzt eine Datenbank, in der später alle Ablesungen seit 1979 liegen.

## 0.1.1 – 2026-12-26

- Für die Entwicklung startet ein einziger Befehl die ganze App, auf Wunsch auch zum Testen am Handy im WLAN.

## 0.1.0 – 2026-12-26

- Erster Stand: Die App startet und zeigt ihren Namen und die Version.
- Grundlage für alles Weitere: Prüfungen vor jedem Commit, automatische Tests und Versionsnummern.
