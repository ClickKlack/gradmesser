import { describe, expect, it, vi } from 'vitest';
import {
  chartPng,
  IMAGE_SCALE,
  PADDING,
  SOURCE_HEIGHT,
  TITLE_HEIGHT,
} from '../src/export/chart-image';

function fakeCanvas(blob: Blob | null, withContext = true) {
  const context = {
    scale: vi.fn(),
    fillRect: vi.fn(),
    fillText: vi.fn(),
    drawImage: vi.fn(),
    fillStyle: '',
    font: '',
    textBaseline: '',
  };
  const canvas = {
    width: 0,
    height: 0,
    getContext: vi.fn(() => (withContext ? context : null)),
    toBlob: vi.fn((callback: (value: Blob | null) => void, type: string) => {
      expect(type).toBe('image/png');
      callback(blob);
    }),
  };
  return { canvas, context };
}

describe('chartPng', () => {
  const image = { width: 1 } as unknown as CanvasImageSource;

  it('zeichnet Titel und Diagramm auf weißen Grund in doppelter Auflösung', async () => {
    const png = new Blob(['png'], { type: 'image/png' });
    const { canvas, context } = fakeCanvas(png);
    const loadImage = vi.fn().mockResolvedValue(image);

    const result = await chartPng('data:svg', { width: 600, height: 300 }, 'Jahresverlauf', null, {
      loadImage,
      createCanvas: () => canvas as unknown as HTMLCanvasElement,
    });

    expect(result).toBe(png);
    expect(loadImage).toHaveBeenCalledWith('data:svg');
    expect(canvas.width).toBe((600 + 2 * PADDING) * IMAGE_SCALE);
    expect(canvas.height).toBe((300 + TITLE_HEIGHT + PADDING) * IMAGE_SCALE);
    expect(context.scale).toHaveBeenCalledWith(2, 2);
    expect(context.fillRect).toHaveBeenCalledWith(0, 0, 632, 364);
    expect(context.fillText).toHaveBeenCalledWith('Jahresverlauf', PADDING, TITLE_HEIGHT / 2, 600);
    expect(context.drawImage).toHaveBeenCalledWith(image, PADDING, TITLE_HEIGHT, 600, 300);
  });

  it('setzt eine Quelle als kursive Fußzeile darunter', async () => {
    const { canvas, context } = fakeCanvas(new Blob(['png']));
    const fonts: string[] = [];
    context.fillText.mockImplementation(() => fonts.push(context.font));

    await chartPng('data:svg', { width: 600, height: 300 }, 'Monat', 'Quelle: DWD', {
      loadImage: vi.fn().mockResolvedValue(image),
      createCanvas: () => canvas as unknown as HTMLCanvasElement,
    });

    expect(canvas.height).toBe((300 + TITLE_HEIGHT + PADDING + SOURCE_HEIGHT) * IMAGE_SCALE);
    expect(context.fillText).toHaveBeenLastCalledWith(
      'Quelle: DWD',
      PADDING,
      TITLE_HEIGHT + 300 + SOURCE_HEIGHT / 2,
      600,
    );
    expect(fonts[1]).toContain('italic');
  });

  it('scheitert ohne Zeichenbereich', async () => {
    const { canvas } = fakeCanvas(null, false);

    await expect(
      chartPng('data:svg', { width: 10, height: 10 }, 'x', null, {
        loadImage: async () => image,
        createCanvas: () => canvas as unknown as HTMLCanvasElement,
      }),
    ).rejects.toThrow('Kein Zeichenbereich');
  });

  it('scheitert, wenn kein Bild entsteht', async () => {
    const { canvas } = fakeCanvas(null);

    await expect(
      chartPng('data:svg', { width: 10, height: 10 }, 'x', null, {
        loadImage: async () => image,
        createCanvas: () => canvas as unknown as HTMLCanvasElement,
      }),
    ).rejects.toThrow('Bild ließ sich nicht erzeugen.');
  });

  it('lädt das SVG ohne Angabe über ein Bild des Browsers', async () => {
    const created: { src: string; onload: () => void; onerror: () => void }[] = [];
    vi.stubGlobal(
      'Image',
      class {
        src = '';
        onload: () => void = () => undefined;
        onerror: () => void = () => undefined;
        constructor() {
          created.push(this);
        }
      },
    );
    const failing = chartPng('data:svg', { width: 10, height: 10 }, 'x');
    await Promise.resolve();
    created[0]?.onerror();
    await expect(failing).rejects.toThrow('Diagramm ließ sich nicht als Bild laden.');
    expect(created[0]?.src).toBe('data:svg');

    // jsdom hat keinen Zeichenbereich: Nach dem Laden scheitert es dort.
    const loading = chartPng('data:svg', { width: 10, height: 10 }, 'x');
    await Promise.resolve();
    created[1]?.onload();
    await expect(loading).rejects.toThrow('Kein Zeichenbereich');
    vi.unstubAllGlobals();
  });
});
