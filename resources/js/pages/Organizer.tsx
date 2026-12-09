import { type FormEvent, type RefObject, useCallback, useEffect, useRef, useState } from 'react';
import { api, ApiError, links, type OpenPoolInput, type PoolEvent, type PoolKind, type PoolSummary, type PoolView, type Proposal, type WebhookDelivery } from '../api';
import { AdminGate, useAdminSession } from '../components/AdminGate';
import { AskMuse } from '../components/AskMuse';
import { CardEditor } from '../components/CardEditor';
import { Announcer } from '../components/Announcer';
import { ErrorBanner, Layout } from '../components/Layout';
import { SlotGrid } from '../components/SlotGrid';
import { invoicesText, peopleText } from '../lib/draft';
import { describeEvent } from '../lib/events';
import { kindNames, money, slotStatusNames } from '../lib/format';
import { usePoolLive } from '../lib/live';
import { parseInvoices, parsePeople } from '../lib/parse';
import { useNow } from '../lib/use-now';

const selectedFromUrl = () => new URLSearchParams(location.search).get('bolsa');

function select(id: string | null) {
  const url = new URL(location.href);
  if (id) url.searchParams.set('bolsa', id);
  else url.searchParams.delete('bolsa');
  history.pushState(null, '', url);
}

export function OrganizerPage() {
  return (
    <AdminGate>
      <Organizer />
    </AdminGate>
  );
}

function Organizer() {
  const { reject } = useAdminSession();
  const [selected, setSelected] = useState<string | null>(selectedFromUrl);
  const [pools, setPools] = useState<PoolSummary[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  const onApiError = useCallback(
    (e: unknown) => {
      if (e instanceof ApiError && e.status === 401) reject();
      setError(e instanceof ApiError ? e.message : 'Sin conexión con el servidor.');
    },
    [reject],
  );

  const load = useCallback(() => {
    api
      .pools()
      .then((r) => {
        setPools(r.pools);
      })
      .catch(onApiError);
  }, [onApiError]);

  useEffect(() => {
    load();
    const onPop = () => {
      setSelected(selectedFromUrl());
    };
    addEventListener('popstate', onPop);
    return () => {
      removeEventListener('popstate', onPop);
    };
  }, [load]);

  const go = (id: string | null) => {
    select(id);
    setSelected(id);
  };

  return (
    <Layout variant="wide">
      <div className="organizer">
        <nav className="pool-nav" aria-labelledby="nav-title">
          <h2 id="nav-title">Tus bolsas</h2>
          <button type="button" className="primary" onClick={() => { go(null); }} aria-current={selected === null ? 'page' : undefined}>
            Abrir una bolsa
          </button>
          {pools === null ? (
            <p role="status">Cargando…</p>
          ) : pools.length === 0 ? (
            <p className="hint">Aún no abres ninguna.</p>
          ) : (
            <ul>
              {pools.map((p) => (
                <li key={p.id}>
                  <a
                    href={links.organizer(p.id)}
                    aria-current={selected === p.id ? 'page' : undefined}
                    onClick={(e) => {
                      e.preventDefault();
                      go(p.id);
                    }}
                  >
                    <span>{p.title}</span>
                    <span className="hint">
                      {kindNames[p.kind].name}
                      {p.status !== 'open' && ` · ${p.status === 'completed' ? 'completa' : 'cerrada'}`}
                    </span>
                  </a>
                </li>
              ))}
            </ul>
          )}
        </nav>
        <div className="organizer-main">
          {error && <ErrorBanner>{error}</ErrorBanner>}
          {selected ? (
            <PoolPanel key={selected} poolId={selected} onChanged={load} />
          ) : (
            <NewPool
              onOpened={(p) => {
                load();
                go(p.id);
              }}
            />
          )}
        </div>
      </div>
    </Layout>
  );
}

// ── Abrir una bolsa ─────────────────────────────────────────────────────────────────────────────

const kinds = Object.keys(kindNames) as PoolKind[];

function NewPool({ onOpened }: { onOpened: (p: PoolView) => void }) {
  const [draft, setDraft] = useState<Proposal | null>(null);
  const [formKey, setFormKey] = useState(0);
  const formHeading = useRef<HTMLHeadingElement>(null);

  return (
    <section aria-labelledby="new-title" className="new-pool">
      <h1 id="new-title">Abrir una bolsa</h1>
      <AskMuse
        onOpened={onOpened}
        onAdjust={(p) => {
          setDraft(p);
          setFormKey((k) => k + 1);
          requestAnimationFrame(() => {
            formHeading.current?.focus();
            formHeading.current?.scrollIntoView({ block: 'start' });
          });
        }}
      />
      <PoolForm key={formKey} draft={draft} onOpened={onOpened} headingRef={formHeading} />
    </section>
  );
}

const asText = (n: number | undefined) => (n === undefined ? undefined : String(n));

function PoolForm({ onOpened, draft, headingRef }: { onOpened: (p: PoolView) => void; draft: Proposal | null; headingRef: RefObject<HTMLHeadingElement | null> }) {
  const { reject } = useAdminSession();
  const [kind, setKind] = useState<PoolKind>(draft?.kind ?? 'split');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const submit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const text = (k: string) => String(f.get(k) ?? '').trim();
    const num = (k: string) => (text(k) === '' ? undefined : Number(text(k)));
    const input: OpenPoolInput = { kind, title: text('title'), ...(text('description') ? { description: text('description') } : {}) };
    if (kind === 'split') {
      const people = parsePeople(text('people'));
      if (people.invalid.length) return setError(`No entendimos el renglón ${people.invalid.join(', ')} de las personas.`);
      Object.assign(input, { total: num('total'), people: people.items });
    } else if (kind === 'invoices') {
      const invoices = parseInvoices(text('invoices'));
      if (invoices.invalid.length) return setError(`No entendimos el renglón ${invoices.invalid.join(', ')} de las facturas.`);
      Object.assign(input, { invoices: invoices.items });
    } else if (kind === 'gift') {
      Object.assign(input, { goal: num('goal') });
    } else if (kind === 'workshop') {
      Object.assign(input, { seats: num('seats'), price: num('price'), holdMinutes: num('holdMinutes') });
    } else {
      Object.assign(input, { price: num('price') });
    }
    setBusy(true);
    setError(null);
    try {
      onOpened(await api.open(input));
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) reject();
      setError(err instanceof ApiError ? err.message : 'No se pudo abrir la bolsa.');
    } finally {
      setBusy(false);
    }
  };

  return (
    <section aria-labelledby="form-title" className="pool-form">
      <h2 id="form-title" ref={headingRef} tabIndex={-1}>
        {draft ? 'Ajusta el borrador' : 'O llénala tú'}
      </h2>
      {draft && <p className="hint">Viene del borrador de Muse. Revisa los datos y ábrela cuando estén bien.</p>}
      <form onSubmit={(e) => void submit(e)}>
        <fieldset className="kinds">
          <legend>¿Qué vas a cobrar?</legend>
          {kinds.map((k) => (
            <label key={k} className="kind-option">
              <input
                type="radio"
                name="kind"
                value={k}
                checked={kind === k}
                onChange={() => {
                  setKind(k);
                }}
              />
              <span>
                <strong>{kindNames[k].name}</strong>
                <span className="hint">{kindNames[k].hint}</span>
              </span>
            </label>
          ))}
        </fieldset>
        <Field id="title" label="Nombre de la bolsa" hint="Lo ven todos y aparece en el cobro del banco." required maxLength={80} defaultValue={draft?.title} />
        <div className="field">
          <label htmlFor="description">Descripción (opcional)</label>
          <textarea id="description" name="description" rows={2} maxLength={500} defaultValue={draft?.description} />
        </div>
        {kind === 'split' && (
          <>
            <Field id="total" label="Total de la cuenta (pesos)" type="number" min={1} step="0.01" required defaultValue={asText(draft?.total)} />
            <div className="field">
              <label htmlFor="people">Personas, una por renglón</label>
              <span id="people-hint" className="hint">
                Escribe solo el nombre para repartir en partes iguales, o «Ana: 350» para una parte fija. Entre 2 y 50.
              </span>
              <textarea id="people" name="people" rows={5} required aria-describedby="people-hint" data-error="people-error" defaultValue={draft?.people ? peopleText(draft.people) : undefined} />
              <span id="people-error" className="error-msg">
                Escribe al menos dos personas.
              </span>
            </div>
          </>
        )}
        {kind === 'gift' && <Field id="goal" label="Meta (pesos)" type="number" min={1} step="0.01" required defaultValue={asText(draft?.goal)} />}
        {kind === 'workshop' && (
          <>
            <Field id="seats" label="Lugares" type="number" min={1} max={200} required defaultValue={asText(draft?.seats)} />
            <Field id="price" label="Precio por lugar (pesos)" type="number" min={1} step="0.01" required defaultValue={asText(draft?.price)} />
            <Field id="holdMinutes" label="Minutos que se aparta un lugar mientras pagan" type="number" min={1} max={60} defaultValue={asText(draft?.holdMinutes) ?? '10'} />
          </>
        )}
        {kind === 'invoices' && (
          <div className="field">
            <label htmlFor="invoices">Facturas, una por renglón</label>
            <span id="invoices-hint" className="hint">
              Folio, cliente y monto: «F-101, Ferretería López, 1500». Puedes pegar desde una hoja de cálculo.
            </span>
            <textarea id="invoices" name="invoices" rows={5} required aria-describedby="invoices-hint" data-error="invoices-error" defaultValue={draft?.invoices ? invoicesText(draft.invoices) : undefined} />
            <span id="invoices-error" className="error-msg">
              Escribe al menos una factura.
            </span>
          </div>
        )}
        {kind === 'meals' && <Field id="price" label="Precio de una comida (pesos)" type="number" min={1} step="0.01" required defaultValue={asText(draft?.price)} />}
        {error && <ErrorBanner>{error}</ErrorBanner>}
        <button className="primary" type="submit" disabled={busy}>
          {busy ? 'Abriendo…' : 'Abrir la bolsa'}
        </button>
      </form>
    </section>
  );
}

function Field({
  id,
  label,
  hint,
  type = 'text',
  ...rest
}: {
  id: string;
  label: string;
  hint?: string;
  type?: string;
  required?: boolean;
  min?: number;
  max?: number;
  step?: string;
  maxLength?: number;
  defaultValue?: string | undefined;
}) {
  return (
    <div className="field">
      <label htmlFor={id}>{label}</label>
      {hint && (
        <span id={`${id}-hint`} className="hint">
          {hint}
        </span>
      )}
      <input
        id={id}
        name={id}
        type={type}
        inputMode={type === 'number' ? 'decimal' : undefined}
        aria-describedby={hint ? `${id}-hint` : undefined}
        data-error={`${id}-error`}
        {...rest}
      />
      <span id={`${id}-error`} className="error-msg">
        {type === 'number' ? 'Escribe un número válido.' : 'Este dato es obligatorio.'}
      </span>
    </div>
  );
}

// ── Panel de una bolsa ──────────────────────────────────────────────────────────────────────────

function PoolPanel({ poolId, onChanged }: { poolId: string; onChanged: () => void }) {
  const { reject } = useAdminSession();
  const [announcement, setAnnouncement] = useState<string | null>(null);
  const [deliveries, setDeliveries] = useState<WebhookDelivery[]>([]);
  const [notice, setNotice] = useState<string | null>(null);
  const [failure, setFailure] = useState<string | null>(null);
  const loadWebhooks = useCallback(() => {
    api
      .webhooks(poolId)
      .then((r) => {
        setDeliveries(r.deliveries.slice(0, 8));
      })
      .catch(() => undefined);
  }, [poolId]);
  const onEvent = useCallback(
    (e: PoolEvent) => {
      const text = describeEvent(e);
      if (text) setAnnouncement(text);
      loadWebhooks();
    },
    [loadWebhooks],
  );
  const onError = useCallback(
    (e: ApiError) => {
      if (e.status === 401) reject();
    },
    [reject],
  );
  const { pool, error, connection, refresh } = usePoolLive(poolId, { load: api.organizerPool, onEvent, onError });
  const now = useNow(1000);

  useEffect(loadWebhooks, [loadWebhooks]);

  const act = async (fn: () => Promise<unknown>, done: string) => {
    setFailure(null);
    setNotice(null);
    try {
      await fn();
      setNotice(done);
      await refresh();
      onChanged();
      loadWebhooks();
    } catch (e) {
      if (e instanceof ApiError && e.status === 401) reject();
      setFailure(e instanceof ApiError ? e.message : 'No se pudo completar la acción.');
    }
  };

  if (!pool) return error ? <ErrorBanner>{error}</ErrorBanner> : <p role="status">Cargando la bolsa…</p>;

  const refunds = pool.slots.filter((s) => s.status === 'overflow' || s.paidCents > s.dueCents);
  const personal = pool.kind === 'split' || pool.kind === 'invoices';

  return (
    <section className="panel" aria-labelledby="panel-title">
      <header className="panel-head">
        <p className="kind">
          {pool.kindLabel} · {pool.status === 'open' ? 'Abierta' : pool.status === 'completed' ? 'Completa' : 'Cerrada'}
        </p>
        <h1 id="panel-title">{pool.title}</h1>
        <ul className="share" aria-label="Pantallas de esta bolsa">
          <li>
            <a href={links.pool(pool.id)} target="_blank" rel="noopener">
              Página para compartir
            </a>
          </li>
          <li>
            <a href={links.table(pool.id)} target="_blank" rel="noopener">
              Pantalla de mesa
            </a>
          </li>
          {pool.kind === 'meals' && (
            <li>
              <a href={links.counter(pool.id)} target="_blank" rel="noopener">
                Mostrador
              </a>
            </li>
          )}
          {pool.kind === 'gift' && (
            <li>
              <a href={links.card(pool.id)} target="_blank" rel="noopener">
                Tarjeta colectiva
              </a>
            </li>
          )}
        </ul>
        <ConnectionNote connection={connection} />
      </header>

      <div className="numbers">
        <Stat label="Cobrado y confirmado" value={money(pool.totals.paidCents)} testId="paid" />
        {pool.kind !== 'meals' && <Stat label="Por cobrar" value={money(pool.totals.outstandingCents)} testId="outstanding" />}
        {pool.kind === 'workshop' && <Stat label="Lugares libres" value={String(pool.totals.seatsAvailable ?? 0)} testId="seats" />}
        {pool.kind === 'meals' && <Stat label="Comidas por servir" value={String(pool.totals.mealsAvailable ?? 0)} testId="meals" />}
        <Stat label="Por devolver" value={String(refunds.length)} testId="refunds" tone={refunds.length ? 'warn' : undefined} />
      </div>

      <SlotGrid pool={pool} now={now} />
      <Announcer message={announcement} />
      {notice && (
        <p className="notice" role="status">
          {notice}
        </p>
      )}
      {failure && <ErrorBanner>{failure}</ErrorBanner>}

      {refunds.length > 0 && (
        <section className="refunds" aria-labelledby="refunds-title">
          <h2 id="refunds-title">Por devolver</h2>
          <p className="hint">Pagos confirmados que no tienen lugar o que excedieron lo que se debía. Devuélvelos desde tu banca.</p>
          <ul>
            {refunds.map((s) => (
              <li key={s.id}>
                <strong>{s.label}</strong> · {money(s.status === 'overflow' ? s.paidCents : s.paidCents - s.dueCents)} · referencia {s.reference}
              </li>
            ))}
          </ul>
        </section>
      )}

      <section aria-labelledby="slots-title">
        <h2 id="slots-title">Cupos</h2>
        {pool.slots.length === 0 ? (
          <p className="hint">Todavía nadie aparta, aporta ni invita. Comparte la página o pon la pantalla de mesa.</p>
        ) : (
          <div className="table-wrap" tabIndex={0} role="region" aria-label="Tabla de cupos">
            <table className="slots">
              <thead>
                <tr>
                  <th scope="col">Quién</th>
                  <th scope="col">Referencia</th>
                  <th scope="col">Estado</th>
                  <th scope="col" className="num">
                    Debe
                  </th>
                  <th scope="col" className="num">
                    Pagado
                  </th>
                  {personal && <th scope="col">Liga personal</th>}
                </tr>
              </thead>
              <tbody>
                {pool.slots.map((s) => (
                  <tr key={s.id}>
                    <th scope="row">
                      {s.label}
                      {s.units > 1 && ` ×${s.units}`}
                      {s.note && <span className="hint block">{s.note}</span>}
                    </th>
                    <td>{s.reference}</td>
                    <td>
                      <span className={`status status-${s.status}`}>{slotStatusNames[s.status]}</span>
                    </td>
                    <td className="num">{money(s.dueCents)}</td>
                    <td className="num">{money(s.paidCents)}</td>
                    {personal && (
                      <td>
                        <CopyLink path={links.slot(pool.id, s.id)} label={`Copiar liga de ${s.label}`} />
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>

      {pool.kind === 'invoices' && pool.status !== 'closed' && (
        <AddInvoice poolId={pool.id} onAdded={(folio) => void act(async () => undefined, `Factura ${folio} agregada.`)} />
      )}

      {pool.kind === 'gift' && <CardEditor pool={pool} onSaved={() => void refresh()} />}

      <section aria-labelledby="actions-title" className="actions">
        <h2 id="actions-title">Acciones</h2>
        <div className="row">
          <button type="button" className="secondary" onClick={() => void act(() => api.reconcile(), 'Conciliación hecha: se preguntó a Pey por los cobros pendientes.')}>
            Conciliar ahora
          </button>
          {pool.status !== 'closed' && (
            <button
              type="button"
              className="danger"
              onClick={() => {
                if (confirm('¿Cerrar la bolsa? Ya no recibirá pagos nuevos.')) void act(() => api.close(pool.id), 'La bolsa se cerró.');
              }}
            >
              Cerrar la bolsa
            </button>
          )}
        </div>
        <p className="hint">La conciliación también corre sola cada 30 segundos: encuentra pagos cuyo aviso del banco se perdió.</p>
      </section>

      <section aria-labelledby="hooks-title">
        <h2 id="hooks-title">Avisos del banco</h2>
        {deliveries.length === 0 ? (
          <p className="hint">Aquí aparecen los avisos firmados que manda Pey (o el simulador) cuando alguien paga.</p>
        ) : (
          <ul className="deliveries" data-testid="deliveries">
            {deliveries.map((d) => (
              <li key={d.deliveryId}>
                <time dateTime={d.receivedAt}>{new Date(d.receivedAt).toLocaleTimeString('es-MX')}</time> {d.eventType} ·{' '}
                {outcomeName(d.outcome)}
                {d.repeats > 0 && <strong> · repetido {d.repeats === 1 ? '1 vez' : `${d.repeats} veces`}, sin cobrar doble</strong>}
              </li>
            ))}
          </ul>
        )}
      </section>
    </section>
  );
}

const outcomeName = (o: string) =>
  ({ applied: 'aplicado', duplicate: 'ya aplicado', ignored: 'ignorado', unmatched: 'sin cobro que coincida', unconfirmed: 'Pey aún no lo confirma; se reintenta' })[o] ?? o;

function ConnectionNote({ connection }: { connection: string }) {
  return (
    <p className="hint" data-testid="connection">
      {connection === 'live' ? 'En vivo' : connection === 'connecting' ? 'Conectando…' : 'Actualizando cada 2 s'}
    </p>
  );
}

function Stat({ label, value, testId, tone }: { label: string; value: string; testId: string; tone?: 'warn' | undefined }) {
  return (
    <div className={`number${tone ? ` number-${tone}` : ''}`}>
      <span className="number-label">{label}</span>
      <span className="number-value" data-testid={testId}>
        {value}
      </span>
    </div>
  );
}

function CopyLink({ path, label }: { path: string; label: string }) {
  const [copied, setCopied] = useState(false);
  const url = new URL(path, location.origin).toString();
  return (
    <span className="copy">
      <a href={path} target="_blank" rel="noopener">
        Abrir
      </a>
      <button
        type="button"
        className="link-button"
        aria-label={label}
        onClick={() => {
          void navigator.clipboard
            ?.writeText(url)
            .then(() => {
              setCopied(true);
              setTimeout(() => {
                setCopied(false);
              }, 2000);
            })
            .catch(() => undefined);
        }}
      >
        {copied ? 'Copiada' : 'Copiar'}
      </button>
    </span>
  );
}

function AddInvoice({ poolId, onAdded }: { poolId: string; onAdded: (folio: string) => void }) {
  const [error, setError] = useState<string | null>(null);
  const submit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const form = e.currentTarget;
    const f = new FormData(form);
    const folio = String(f.get('folio') ?? '').trim();
    const customer = String(f.get('customer') ?? '').trim();
    try {
      await api.addInvoice(poolId, { folio, ...(customer ? { customer } : {}), amount: Number(f.get('amount')) });
      form.reset();
      setError(null);
      onAdded(folio);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'No se pudo agregar la factura.');
    }
  };
  return (
    <section aria-labelledby="add-invoice-title">
      <h2 id="add-invoice-title">Agregar factura</h2>
      <form className="inline-form" onSubmit={(e) => void submit(e)}>
        <Field id="folio" label="Folio" required maxLength={60} />
        <Field id="customer" label="Cliente (opcional)" maxLength={140} />
        <Field id="amount" label="Monto (pesos)" type="number" min={1} step="0.01" required />
        <button type="submit" className="secondary">
          Agregar
        </button>
      </form>
      {error && <ErrorBanner>{error}</ErrorBanner>}
    </section>
  );
}
