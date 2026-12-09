/**
 * La foto del ticket se reduce en el navegador antes de subirla: menos datos móviles, menos costo
 * en Muse y nada de fotos de 12 MP viajando. 1600 px de lado mayor alcanzan para leer un ticket.
 */
export const MAX_SIDE = 1600;

/** Tamaño que cabe en un cuadro de `max` px sin deformar (nunca agranda). */
export function fitWithin(width: number, height: number, max = MAX_SIDE): { width: number; height: number } {
  const scale = Math.min(1, max / Math.max(width, height));
  return { width: Math.max(1, Math.round(width * scale)), height: Math.max(1, Math.round(height * scale)) };
}

/** Archivo → `data:image/jpeg;base64,...` reducido. Lanza Error con un mensaje para personas. */
export async function shrinkPhoto(file: File, max = MAX_SIDE, quality = 0.82): Promise<string> {
  if (!file.type.startsWith('image/')) throw new Error('Ese archivo no es una foto. Usa JPG, PNG o WebP.');
  let bitmap: ImageBitmap;
  try {
    bitmap = await createImageBitmap(file);
  } catch {
    throw new Error('No pudimos abrir esa foto. Prueba con JPG o PNG.');
  }
  const size = fitWithin(bitmap.width, bitmap.height, max);
  const canvas = document.createElement('canvas');
  canvas.width = size.width;
  canvas.height = size.height;
  const ctx = canvas.getContext('2d');
  if (!ctx) throw new Error('Tu navegador no pudo preparar la foto.');
  ctx.drawImage(bitmap, 0, 0, size.width, size.height);
  bitmap.close();
  return canvas.toDataURL('image/jpeg', quality);
}
