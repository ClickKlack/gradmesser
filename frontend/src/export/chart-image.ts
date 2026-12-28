/** Was das Bild vom Browser braucht; im Test ersetzbar. */
export interface ImageEnvironment {
  loadImage: (url: string) => Promise<CanvasImageSource>;
  createCanvas: () => HTMLCanvasElement;
}

function browserEnvironment(): ImageEnvironment {
  return {
    loadImage: (url) =>
      new Promise((resolve, reject) => {
        const image = new Image();
        image.onload = () => resolve(image);
        image.onerror = () => reject(new Error('Diagramm ließ sich nicht als Bild laden.'));
        image.src = url;
      }),
    createCanvas: () => document.createElement('canvas'),
  };
}

/** Doppelte Auflösung, damit das Bild auch gedruckt oder vergrößert scharf bleibt. */
export const IMAGE_SCALE = 2;
export const TITLE_HEIGHT = 48;
export const PADDING = 16;
export const SOURCE_HEIGHT = 32;
const TITLE_FONT = '600 20px system-ui, sans-serif';
const SOURCE_FONT = 'italic 16px system-ui, sans-serif';
const TEXT_COLOR = '#1a1a1a';

/**
 * Macht aus dem SVG eines Diagramms ein PNG mit weißem Grund und dem Titel
 * darüber (SPEC 8), damit das Bild auch ohne die App verständlich ist. Eine
 * Quelle steht als Fußzeile darunter, weil das Bild ohne die Seite weitergeht.
 */
export async function chartPng(
  svgUrl: string,
  size: { width: number; height: number },
  title: string,
  source: string | null = null,
  environment: ImageEnvironment = browserEnvironment(),
): Promise<Blob> {
  const image = await environment.loadImage(svgUrl);
  const width = size.width + 2 * PADDING;
  const footer = source === null ? 0 : SOURCE_HEIGHT;
  const height = size.height + TITLE_HEIGHT + PADDING + footer;
  const canvas = environment.createCanvas();
  canvas.width = width * IMAGE_SCALE;
  canvas.height = height * IMAGE_SCALE;
  const context = canvas.getContext('2d');
  if (context === null) {
    throw new Error('Kein Zeichenbereich für das Bild.');
  }
  context.scale(IMAGE_SCALE, IMAGE_SCALE);
  context.fillStyle = '#ffffff';
  context.fillRect(0, 0, width, height);
  context.fillStyle = TEXT_COLOR;
  context.font = TITLE_FONT;
  context.textBaseline = 'middle';
  context.fillText(title, PADDING, TITLE_HEIGHT / 2, size.width);
  context.drawImage(image, PADDING, TITLE_HEIGHT, size.width, size.height);
  if (source !== null) {
    context.font = SOURCE_FONT;
    context.fillText(source, PADDING, TITLE_HEIGHT + size.height + SOURCE_HEIGHT / 2, size.width);
  }
  return new Promise((resolve, reject) => {
    canvas.toBlob((blob) => {
      if (blob === null) {
        reject(new Error('Bild ließ sich nicht erzeugen.'));
      } else {
        resolve(blob);
      }
    }, 'image/png');
  });
}
