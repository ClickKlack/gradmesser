import { describe, expect, it, vi } from 'vitest';
import type { IncomingMessage, ServerResponse } from 'node:http';
import {
  devServiceWorkerPlugin,
  resetServiceWorker,
  RESET_SCRIPT,
} from '../../build/dev-service-worker.ts';

function fakeResponse() {
  const headers: Record<string, string> = {};
  let body: string | undefined;
  const response = {
    setHeader: (name: string, value: string) => {
      headers[name] = value;
    },
    end: (chunk: string) => {
      body = chunk;
    },
  } as unknown as ServerResponse;
  return { response, headers, body: () => body };
}

function handle(url: string | undefined) {
  const fake = fakeResponse();
  const next = vi.fn();
  resetServiceWorker({ url } as IncomingMessage, fake.response, next);
  return { ...fake, next };
}

describe('Service Worker im Entwicklungsserver', () => {
  it('liefert unter /sw.js den Ersatz ohne Zwischenspeicher', () => {
    const result = handle('/sw.js');
    expect(result.next).not.toHaveBeenCalled();
    expect(result.body()).toBe(RESET_SCRIPT);
    expect(result.headers['Content-Type']).toBe('text/javascript; charset=utf-8');
    expect(result.headers['Cache-Control']).toBe('no-store');
  });

  it('erkennt /sw.js auch mit Abfrageteil', () => {
    expect(handle('/sw.js?v=1').body()).toBe(RESET_SCRIPT);
  });

  it('reicht alle anderen Pfade weiter', () => {
    for (const url of ['/', '/sw.json', '/assets/sw.js', '/sw.js/', undefined]) {
      const result = handle(url);
      expect(result.next).toHaveBeenCalledOnce();
      expect(result.body()).toBeUndefined();
    }
  });

  it('meldet sich ab, leert die Caches und lädt Seiten neu', () => {
    expect(RESET_SCRIPT).toContain('self.skipWaiting()');
    expect(RESET_SCRIPT).toContain('caches.delete(key)');
    expect(RESET_SCRIPT).toContain('self.registration.unregister()');
    expect(RESET_SCRIPT).toContain('client.navigate(client.url)');
    expect(() => new Function(RESET_SCRIPT)).not.toThrow();
  });

  it('gilt nur im Entwicklungsserver und hängt sich vor die Dateien aus public/', () => {
    const plugin = devServiceWorkerPlugin();
    expect(plugin.apply).toBe('serve');
    const use = vi.fn();
    const hook = plugin.configureServer;
    if (typeof hook !== 'function') {
      throw new Error('configureServer fehlt');
    }
    const result: unknown = hook.call({} as never, { middlewares: { use } } as never);
    expect(result).toBeUndefined();
    expect(use).toHaveBeenCalledWith(resetServiceWorker);
  });
});
