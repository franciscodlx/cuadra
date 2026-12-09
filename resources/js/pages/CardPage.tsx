import { ErrorBanner, Layout } from '../components/Layout';
import { usePoolLive } from '../lib/live';

/**
 * 17. La tarjeta colectiva del regalo: la dedicatoria confirmada y, en cuadrícula, quienes aportaron
 * con su mensaje (solo aportaciones ya pagadas; nunca montos). Se puede imprimir.
 */
export function CardPage({ poolId }: { poolId: string }) {
  const { pool, error } = usePoolLive(poolId);

  if (!pool) {
    return <Layout>{error ? <ErrorBanner>{error}</ErrorBanner> : <p role="status">Cargando la tarjeta…</p>}</Layout>;
  }
  if (pool.kind !== 'gift') {
    return (
      <Layout>
        <ErrorBanner>Esta bolsa no es un regalo colectivo: no tiene tarjeta.</ErrorBanner>
      </Layout>
    );
  }
  const signers = pool.slots.filter((s) => s.status === 'paid');

  return (
    <Layout>
      <article className="card" aria-labelledby="card-heading">
        <h1 id="card-heading">{pool.title}</h1>
        {pool.dedication ? (
          <p className="dedication" data-testid="dedication">
            {pool.dedication}
          </p>
        ) : (
          <p className="hint">Quien organiza todavía no escribe la dedicatoria.</p>
        )}
        {signers.length === 0 ? (
          <p className="hint">Todavía nadie firma. Cada aportación agrega un nombre y su mensaje.</p>
        ) : (
          <ul className="signers" aria-label={signers.length === 1 ? 'Firma 1 persona' : `Firman ${signers.length} personas`}>
            {signers.map((s) => (
              <li key={s.id}>
                {s.note && <q>{s.note}</q>}
                <span className="signer">{s.label}</span>
              </li>
            ))}
          </ul>
        )}
      </article>
      <p className="no-print">
        <button type="button" className="secondary" onClick={() => window.print()}>
          Imprimir la tarjeta
        </button>
      </p>
    </Layout>
  );
}
