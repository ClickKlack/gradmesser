import qrcode from 'qrcode-generator';

/**
 * SVG-Pfad eines QR-Codes, ein Quadrat je dunklem Modul. Als Pfad statt als
 * fertiges SVG, damit die Oberfläche kein v-html braucht.
 */
export function qrPath(text: string): { size: number; path: string } {
  // Stufe M verkraftet etwa 15 % Verschmutzung oder Spiegelung auf dem Bildschirm.
  const code = qrcode(0, 'M');
  code.addData(text);
  code.make();
  const size = code.getModuleCount();
  const parts: string[] = [];
  for (let row = 0; row < size; row++) {
    for (let col = 0; col < size; col++) {
      if (code.isDark(row, col)) {
        parts.push(`M${col} ${row}h1v1h-1z`);
      }
    }
  }
  return { size, path: parts.join('') };
}
