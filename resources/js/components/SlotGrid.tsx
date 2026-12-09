import type { PoolView } from '../api';
import { gridOf } from '../lib/grid';

const legend: Record<string, Record<string, string>> = {
  gift: { paid: 'Aportado', open: 'Falta' },
  meals: { paid: 'Lista para servir', served: 'Servida' },
  workshop: { paid: 'Pagado', held: 'Apartado', open: 'Libre' },
  invoices: { paid: 'Pagada', partial: 'Abonada', open: 'Por cobrar' },
  split: { paid: 'Pagó', partial: 'Abonó', open: 'Falta' },
};

/**
 * La cuadrícula de cupos: la firma visual de Cuadra. Los cuadros son decorativos para el lector
 * de pantalla (role="img" con el resumen en palabras); la leyenda explica los estados con texto
 * y patrón, no solo con color.
 */
export function SlotGrid({ pool, now, size = 'md' }: { pool: PoolView; now: number; size?: 'md' | 'lg' }) {
  const grid = gridOf(pool, now);
  const keys = legend[pool.kind] ?? {};
  return (
    <figure className={`cuadricula cuadricula-${size}`} data-kind={pool.kind}>
      <div className="cells" role="img" aria-label={grid.summary} data-testid="grid">
        {grid.cells.length === 0 ? (
          <span className="cell cell-empty" aria-hidden="true" />
        ) : (
          grid.cells.map((c) => (
            <span key={c.key} className={`cell cell-${c.state}`} aria-hidden="true">
              {c.mark}
            </span>
          ))
        )}
      </div>
      <figcaption>
        <p className="grid-summary" data-testid="grid-summary">
          {grid.summary}
        </p>
        <ul className="legend" aria-label="Qué significa cada cuadro">
          {Object.entries(keys).map(([state, label]) => (
            <li key={state}>
              <span className={`cell cell-${state} cell-key`} aria-hidden="true" />
              {label}
            </li>
          ))}
        </ul>
      </figcaption>
    </figure>
  );
}
