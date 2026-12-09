import { useCallback, useState } from 'react';
import { api, ApiError, type PoolEvent } from '../api';
import { AdminGate, useAdminSession } from '../components/AdminGate';
import { Announcer } from '../components/Announcer';
import { ErrorBanner, Layout } from '../components/Layout';
import { SlotGrid } from '../components/SlotGrid';
import { describeEvent } from '../lib/events';
import { usePoolLive } from '../lib/live';
import { useNow } from '../lib/use-now';

/** 20. El mostrador: solo puede servir una comida que alguien ya pagó. */
export function CounterPage({ poolId }: { poolId: string }) {
  return (
    <AdminGate>
      <Counter poolId={poolId} />
    </AdminGate>
  );
}

function Counter({ poolId }: { poolId: string }) {
  const { reject } = useAdminSession();
  const [announcement, setAnnouncement] = useState<string | null>(null);
  const onEvent = useCallback((e: PoolEvent) => {
    if (e.type === 'SlotPaid') setAnnouncement(describeEvent(e));
  }, []);
  const { pool, error, connection, refresh } = usePoolLive(poolId, { onEvent });
  const now = useNow(5000);
  const [served, setServed] = useState<{ sponsor: string; message: string | null } | null>(null);
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);

  const serve = async () => {
    setBusy(true);
    setFailure(null);
    try {
      const r = await api.serveMeal(poolId);
      setServed(r);
      setAnnouncement(`Servida. La invitó ${r.sponsor}.`);
      await refresh();
    } catch (e) {
      if (e instanceof ApiError && e.status === 401) reject();
      setFailure(e instanceof ApiError ? e.message : 'No se pudo registrar. Intenta de nuevo.');
    } finally {
      setBusy(false);
    }
  };

  if (!pool) {
    return (
      <Layout connection={connection}>
        {error ? <ErrorBanner>{error}</ErrorBanner> : <p role="status">Cargando el mostrador…</p>}
      </Layout>
    );
  }
  const available = pool.totals.mealsAvailable ?? 0;

  return (
    <Layout connection={connection}>
      <section className="counter" aria-labelledby="counter-title">
        <p className="kind">Mostrador · {pool.title}</p>
        <h1 id="counter-title">
          <span className="figure" data-testid="meals-available">
            {available}
          </span>{' '}
          {available === 1 ? 'comida pagada lista' : 'comidas pagadas listas'}
        </h1>
        <button type="button" className="primary huge" onClick={() => void serve()} disabled={busy || available === 0}>
          Servir una comida
        </button>
        {available === 0 && <p className="hint">Cuando alguien invite una comida y su pago se confirme, aparece aquí.</p>}
        {failure && <ErrorBanner>{failure}</ErrorBanner>}
        <Announcer message={announcement} />
        {served && (
          <blockquote className="served" data-testid="served">
            <p>Hoy te invita {served.sponsor}.</p>
            {served.message && <p className="served-msg">«{served.message}»</p>}
          </blockquote>
        )}
        <SlotGrid pool={pool} now={now} />
      </section>
    </Layout>
  );
}
