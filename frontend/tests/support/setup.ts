import 'fake-indexeddb/auto';
import { IDBFactory } from 'fake-indexeddb';
import { beforeEach } from 'vitest';

// Jeder Test beginnt mit einer leeren IndexedDB, sonst hinge er von der Reihenfolge ab.
beforeEach(() => {
  globalThis.indexedDB = new IDBFactory();
});
