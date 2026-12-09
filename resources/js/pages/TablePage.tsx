import { useCallback, useEffect, useState } from 'react';
import { links, type PoolEvent, type PoolView } from '../api';
import { ErrorBanner, Layout } from '../components/Layout';
import { Qr } from '../components/Qr';
import { SlotGrid } from '../components/SlotGrid';
import { describeEvent } from '../lib/events';
import { money, plural } from '../lib/format';
import { gridOf } from '../lib/grid';
import { usePoolLive } from '../lib/live';
import { useNow } from '../lib/use-now';

interface Line {
  key: number;
  text: string;
  at: string;
}

/**
 * La pantalla de la mesa o del salón (tele, laptop, tablet en el mostrador): el QR para entrar
 * a la bolsa y la cuadrícula llenándose en vivo. No es un QR de cobro: cada quien paga en su celular.
 */
export function TablePage({ poolId }: { poolId: string }) {
  const [lines, setLines] = useState<Line[]>([]);
  const onEvent = useCallback((e: PoolEvent) => {
    const text = describeEvent(e);
    if (text) setLines((prev) => [{ key: e.sequence, text, at: e.occurredAt }, ...prev].slice(0, 6));
  }, []);
  const { pool, error, connection } = usePoolLive(poolId, { onEvent });
  const now = useNow(1000);

  useEffect(() => {
    if (pool) document.title = `${pool.title} · mesa · Cuadra`;
  }, [pool]);

  if (!pool) {
    return (
      <Layout connection={connection} variant="stage">
        {error ? <ErrorBanner>{error}</ErrorBanner> : <p role="status">Cargando la bolsa…</p>}
      </Layout>
    );
  }

  const url = new URL(links.pool(pool.id), location.origin).toString();
  const progress = gridOf(pool, now).progress;

  return (
    <Layout connection={connection} variant="stage">
      <div className="table-screen">
        <section className="join" aria-labelledby="join-title">
          <p className="kind">{pool.kindLabel}</p>
          <h1 id="join-title">{pool.title}</h1>
          <Qr value={url} label={`Código QR para abrir la bolsa ${pool.title} en tu celular`} size={300} />
          <p className="join-cta">{pool.status === 'closed' ? 'La bolsa se cerró.' : 'Escanea con la cámara y paga tu parte desde tu celular.'}</p>
          <p className="join-url">{url.replace(/^https?:\/\//, '')}</p>
        </section>
        <section className="board" aria-labelledby="board-title">
          <h2 id="board-title" className="visually-hidden">
            Cómo va la bolsa
          </h2>
          <Headline pool={pool} />
          <div className="meter" aria-hidden="true">
            <span style={{ inlineSize: `${Math.round(progress * 100)}%` }} />
          </div>
          <SlotGrid pool={pool} now={now} size="lg" />
          {pool.status === 'completed' && (
            <p className="done-banner big" data-testid="completed">
              ¡Cuadró!
            </p>
          )}
          <ol className="ticker" aria-live="polite" aria-label="Lo último que pasó" data-testid="ticker">
            {lines.map((l) => (
              <li key={l.key}>
                <time dateTime={l.at}>{new Date(l.at).toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' })}</time> {l.text}
              </li>
            ))}
          </ol>
        </section>
      </div>
    </Layout>
  );
}

/** El número que importa en cada caso, en grande. */
function Headline({ pool }: { pool: PoolView }) {
  const t = pool.totals;
  switch (pool.kind) {
    case 'workshop':
      return (
        <p className="headline" data-testid="headline">
          <span className="figure">{t.seatsAvailable ?? 0}</span> {(t.seatsAvailable ?? 0) === 1 ? 'lugar libre' : 'lugares libres'}
        </p>
      );
    case 'meals':
      return (
        <p className="headline" data-testid="headline">
          <span className="figure">{t.mealsAvailable ?? 0}</span> {(t.mealsAvailable ?? 0) === 1 ? 'comida pagada' : 'comidas pagadas'} para quien
          la necesite
        </p>
      );
    case 'gift':
      return (
        <p className="headline" data-testid="headline">
          <span className="figure">{money(t.paidCents)}</span> de {money(pool.goalCents ?? 0)}
        </p>
      );
    default:
      return (
        <p className="headline" data-testid="headline">
          <span className="figure">{money(t.outstandingCents)}</span> por cobrar · {plural(t.slotsPaid, 'pagó', 'pagaron')} de {t.slots}
        </p>
      );
  }
}
