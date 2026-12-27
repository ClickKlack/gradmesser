import 'fake-indexeddb/auto';
import { IDBFactory } from 'fake-indexeddb';
import { beforeEach } from 'vitest';

// Jeder Test beginnt mit einer leeren IndexedDB, sonst hinge er von der Reihenfolge ab.
beforeEach(() => {
  globalThis.indexedDB = new IDBFactory();
});

// jsdom kann nicht zeichnen und warnt bei jedem Aufruf. Die Diagrammbibliothek kommt
// mit „keine Zeichenfläche“ zurecht; geprüft werden Daten und Beschriftungen, nicht das Bild.
HTMLCanvasElement.prototype.getContext = () => null;
