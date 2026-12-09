/**
 * Avisos en vivo («Ana ya pagó.»): región aria-live educada. El último aviso queda visible
 * para quien no usa lector de pantalla.
 */
export function Announcer({ message }: { message: string | null }) {
  return (
    <p className="announcer" aria-live="polite" aria-atomic="true" data-testid="announcer">
      {message ?? ''}
    </p>
  );
}
