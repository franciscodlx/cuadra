import { type FormEvent, useCallback, useEffect, useState } from 'react';
import { api, ApiError, links, type Channel, type PayInput, type PaymentTicket, type PoolEvent, type PoolView, type SlotLink } from '../api';
import { boot } from '../boot';
import { Announcer } from '../components/Announcer';
import { ErrorBanner, Layout } from '../components/Layout';
import { ChannelFields, PaymentWaiting, pendingPayment, phoneFrom } from '../components/PayFlow';
import { SlotGrid } from '../components/SlotGrid';
import { describeEvent } from '../lib/events';
import { money, slotStatusNames } from '../lib/format';
import { usePoolLive } from '../lib/live';
import { defaultChannel, isCodiOff } from '../lib/payment';
import { useNow } from '../lib/use-now';

/** La bolsa en el celular: ver cómo va, elegir tu parte y pagarla. */
export function PoolPage({ poolId, slotId }: { poolId: string; slotId: string | null }) {
  const [announcement, setAnnouncement] = useState<string | null>(null);
  const onEvent = useCallback((e: PoolEvent) => {
    const text = describeEvent(e);
    if (text) setAnnouncement(text);
  }, []);
  const { pool, error, connection } = usePoolLive(poolId, { onEvent });
  const now = useNow(1000);
  const [paying, setPaying] = useState<{ id: string; ticket: PaymentTicket | null } | null>(() => {
    const id = pendingPayment.get(poolId);
    return id ? { id, ticket: null } : null;
  });

  useEffect(() => {
    if (pool) document.title = `${pool.title} · Cuadra`;
  }, [pool]);

  if (!pool) {
    return (
      <Layout connection={connection}>
        {error ? <ErrorBanner>{error}</ErrorBanner> : <p role="status">Cargando la bolsa…</p>}
      </Layout>
    );
  }

  const started = (ticket: PaymentTicket) => {
    pendingPayment.set(poolId, ticket.paymentRequestId);
    setPaying({ id: ticket.paymentRequestId, ticket });
  };

  return (
    <Layout connection={connection}>
      <article className="pool">
        <header className="pool-head">
          <p className="kind">{pool.kindLabel}</p>
          <h1>{pool.title}</h1>
          {pool.description && <p className="lede">{pool.description}</p>}
        </header>
        <SlotGrid pool={pool} now={now} />
        <Announcer message={announcement} />
        {pool.status === 'completed' && pool.kind !== 'invoices' && (
          <p className="done-banner" data-testid="completed">
            ¡Cuadró! {pool.kind === 'gift' ? 'La meta se alcanzó.' : pool.kind === 'workshop' ? 'Todos los lugares están pagados.' : 'Todos pagaron su parte.'}
          </p>
        )}
        {error && <ErrorBanner>{error}</ErrorBanner>}
        {paying ? (
          <PaymentWaiting
            poolId={poolId}
            paymentRequestId={paying.id}
            ticket={paying.ticket}
            onFinish={() => {
              setPaying(null);
            }}
          />
        ) : pool.status === 'closed' ? (
          <p className="done-banner">Esta bolsa ya se cerró y no recibe pagos.</p>
        ) : (
          <PayForm pool={pool} slotId={slotId} onTicket={started} />
        )}
        <PublicList pool={pool} />
      </article>
    </Layout>
  );
}

function PayForm({ pool, slotId, onTicket }: { pool: PoolView; slotId: string | null; onTicket: (t: PaymentTicket) => void }) {
  const [codi, setCodi] = useState(boot.codi);
  const [channel, setChannel] = useState<Channel>(defaultChannel(boot.codi));
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [link, setLink] = useState<SlotLink | null>(null);

  useEffect(() => {
    if (pool.kind !== 'invoices' || !slotId) return;
    api
      .slot(pool.id, slotId)
      .then(setLink)
      .catch((e: unknown) => {
        setError(e instanceof ApiError ? e.message : 'No encontramos tu factura.');
      });
  }, [pool.id, pool.kind, slotId]);

  const submit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const form = new FormData(e.currentTarget);
    const phone = phoneFrom(form, channel);
    if (phone === null) return;
    const text = (k: string) => String(form.get(k) ?? '').trim() || undefined;
    const num = (k: string) => (text(k) ? Number(text(k)) : undefined);
    const message = text('message');
    const amount = text('amount') === 'otro' ? num('otherAmount') : num('amount');
    const input: PayInput = {
      channel,
      ...(phone ? { phone } : {}),
      ...(pool.kind === 'split' ? { slotId: text('slotId') ?? '' } : {}),
      ...(pool.kind === 'invoices' && slotId ? { slotId } : {}),
      ...(['gift', 'workshop', 'meals'].includes(pool.kind) ? { name: text('name') ?? '' } : {}),
      ...(pool.kind === 'gift' && amount ? { amount } : {}),
      ...((pool.kind === 'workshop' || pool.kind === 'meals') ? { units: num('units') ?? 1 } : {}),
      ...(message ? { message } : {}),
    };
    setBusy(true);
    setError(null);
    try {
      onTicket(await api.pay(pool.id, input));
    } catch (err) {
      if (isCodiOff(err)) {
        // No se apartó ni se cobró nada: se ofrece la tarjeta y lo escrito se queda en el formulario.
        setCodi(false);
        setChannel('link');
        setError('CoDi todavía no está activo. No se cobró nada: ya quedó elegida la tarjeta, confírmalo otra vez para pagar.');
        return;
      }
      setError(err instanceof ApiError ? err.message : 'No se pudo pedir el cobro. Revisa tu conexión.');
    } finally {
      setBusy(false);
    }
  };

  if (pool.kind === 'invoices' && !slotId) {
    return (
      <p className="note-box">
        Cada factura tiene su propia liga de pago. Ábrela desde el mensaje que te mandaron para ver tu saldo y pagarlo.
      </p>
    );
  }
  if (pool.kind === 'workshop' && (pool.totals.seatsAvailable ?? 0) === 0) {
    return (
      <p className="note-box" data-testid="sold-out">
        No hay lugares libres ahora. Si un apartado vence sin pagarse, el lugar vuelve a aparecer aquí.
      </p>
    );
  }

  const button = {
    split: 'Pagar mi parte',
    gift: 'Aportar',
    workshop: 'Apartar y pagar',
    invoices: 'Pagar factura',
    meals: 'Invitar',
  }[pool.kind];

  return (
    <form className="pay-form" onSubmit={(e) => void submit(e)} aria-labelledby="pay-title" noValidate={false}>
      <h2 id="pay-title">{pool.kind === 'split' ? 'Elige tu parte' : pool.kind === 'invoices' ? 'Tu factura' : 'Tu parte'}</h2>
      <KindFields pool={pool} link={link} preselected={slotId} />
      <ChannelFields channel={channel} onChannel={setChannel} codi={codi} />
      {error && <ErrorBanner>{error}</ErrorBanner>}
      <button className="primary" type="submit" disabled={busy}>
        {busy ? 'Pidiendo el cobro…' : button}
      </button>
    </form>
  );
}

function KindFields({ pool, link, preselected }: { pool: PoolView; link: SlotLink | null; preselected: string | null }) {
  const price = pool.unitPriceCents ?? 0;
  const [units, setUnits] = useState(1);
  const [gift, setGift] = useState('200');

  switch (pool.kind) {
    case 'split': {
      const open = pool.slots.filter((s) => s.status !== 'paid' && s.status !== 'overflow');
      if (open.length === 0) return <p>Todas las partes están pagadas.</p>;
      return (
        <fieldset className="choices">
          <legend>¿Quién eres?</legend>
          {open.map((s, i) => (
            <label key={s.id} className="choice">
              <input
                type="radio"
                name="slotId"
                value={s.id}
                required
                defaultChecked={preselected ? preselected === s.id : i === 0 && open.length === 1}
              />
              <span>
                <strong>{s.label}</strong>
                <span className="hint">
                  {s.status === 'partial' ? `Faltan ${money(s.remainingCents)} de ${money(s.dueCents)}` : money(s.dueCents)}
                </span>
              </span>
            </label>
          ))}
        </fieldset>
      );
    }
    case 'invoices':
      if (!link) return <p role="status">Cargando tu factura…</p>;
      return (
        <dl className="facts">
          <div>
            <dt>Factura</dt>
            <dd>{link.slot.label}</dd>
          </div>
          {link.slot.note && (
            <div>
              <dt>Cliente</dt>
              <dd>{link.slot.note}</dd>
            </div>
          )}
          <div>
            <dt>Saldo</dt>
            <dd data-testid="balance">
              {link.slot.status === 'paid' ? 'Pagada' : `${money(link.slot.remainingCents)} de ${money(link.slot.dueCents)}`}
            </dd>
          </div>
          <div>
            <dt>Referencia</dt>
            <dd>{link.slot.reference}</dd>
          </div>
        </dl>
      );
    case 'gift':
      return (
        <>
          <NameField />
          <fieldset className="chips">
            <legend>¿Cuánto quieres aportar?</legend>
            {['100', '200', '500', 'otro'].map((v) => (
              <label key={v} className="chip">
                <input
                  type="radio"
                  name="amount"
                  value={v}
                  checked={gift === v}
                  onChange={() => {
                    setGift(v);
                  }}
                />
                <span>{v === 'otro' ? 'Otra cantidad' : money(Number(v) * 100)}</span>
              </label>
            ))}
          </fieldset>
          {gift === 'otro' && (
            <div className="field">
              <label htmlFor="otherAmount">Cantidad en pesos</label>
              <input id="otherAmount" name="otherAmount" type="number" inputMode="decimal" min={1} max={100000} step="0.01" required data-error="other-error" />
              <span id="other-error" className="error-msg">
                Escribe una cantidad desde $1.
              </span>
            </div>
          )}
          <MessageField label="Mensaje para la tarjeta (opcional)" />
        </>
      );
    case 'workshop': {
      const max = Math.min(4, pool.totals.seatsAvailable ?? 1);
      return (
        <>
          <NameField />
          <div className="field">
            <label htmlFor="units">Lugares</label>
            <select
              id="units"
              name="units"
              value={units}
              onChange={(e) => {
                setUnits(Number(e.target.value));
              }}
            >
              {Array.from({ length: max }, (_, i) => i + 1).map((n) => (
                <option key={n} value={n}>
                  {n} {n === 1 ? 'lugar' : 'lugares'} · {money(n * price)}
                </option>
              ))}
            </select>
            <span className="hint">
              Te apartamos {units === 1 ? 'el lugar' : 'los lugares'} {Math.round((pool.holdSeconds ?? 600) / 60)} minutos mientras pagas. Quedan{' '}
              {pool.totals.seatsAvailable} libres.
            </span>
          </div>
        </>
      );
    }
    case 'meals':
      return (
        <>
          <NameField />
          <div className="field">
            <label htmlFor="units">Comidas que invitas</label>
            <select
              id="units"
              name="units"
              value={units}
              onChange={(e) => {
                setUnits(Number(e.target.value));
              }}
            >
              {[1, 2, 3, 5, 10].map((n) => (
                <option key={n} value={n}>
                  {n} {n === 1 ? 'comida' : 'comidas'} · {money(n * price)}
                </option>
              ))}
            </select>
          </div>
          <MessageField label="Mensaje para quien la reciba (opcional)" />
        </>
      );
  }
}

function NameField() {
  return (
    <div className="field">
      <label htmlFor="name">Tu nombre</label>
      <input id="name" name="name" type="text" autoComplete="given-name" maxLength={60} required data-error="name-error" />
      <span id="name-error" className="error-msg">
        Escribe tu nombre.
      </span>
    </div>
  );
}

function MessageField({ label }: { label: string }) {
  return (
    <div className="field">
      <label htmlFor="message">{label}</label>
      <textarea id="message" name="message" maxLength={140} rows={2} />
    </div>
  );
}

/** Lo que cualquiera puede ver (GetPoolView cuida la privacidad: sin facturas ajenas). */
function PublicList({ pool }: { pool: PoolView }) {
  if (pool.kind === 'invoices' || pool.slots.length === 0) return null;
  if (pool.kind === 'gift' || pool.kind === 'meals') {
    return (
      <section className="messages" aria-labelledby="msgs-title">
        <h2 id="msgs-title">{pool.kind === 'gift' ? 'Quién ya aportó' : 'Quién invita'}</h2>
        {pool.kind === 'gift' && pool.dedication && (
          <p>
            <a href={links.card(pool.id)}>Ver la tarjeta colectiva</a>
          </p>
        )}
        <ul>
          {pool.slots.map((s) => (
            <li key={s.id}>
              <strong>{s.label}</strong>
              {pool.kind === 'meals' && <> · {s.units === 1 ? '1 comida' : `${s.units} comidas`}</>}
              {s.note && <q>{s.note}</q>}
            </li>
          ))}
        </ul>
      </section>
    );
  }
  return (
    <section className="people" aria-labelledby="people-title">
      <h2 id="people-title">{pool.kind === 'workshop' ? 'Lugares' : 'Las partes'}</h2>
      <ul>
        {pool.slots.map((s) => (
          <li key={s.id} className={`row-${s.status}`}>
            <span>
              {s.label}
              {s.units > 1 && ` (${s.units})`}
            </span>
            <span className={`status status-${s.status}`}>{slotStatusNames[s.status]}</span>
          </li>
        ))}
      </ul>
    </section>
  );
}
