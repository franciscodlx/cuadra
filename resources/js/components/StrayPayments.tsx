import { type FormEvent, useCallback, useEffect, useId, useState } from 'react';
import { api, ApiError, type MatchSuggestion, type StrayPayment } from '../api';
import { boot } from '../boot';
import { confidenceNames } from '../lib/csv';
import { money } from '../lib/format';
import { useAdminSession } from './AdminGate';
import { ErrorBanner } from './Layout';

/**
 * «Pagos por revisar» (ADR 0010): dinero confirmado por el banco que no trae el cobro de Cuadra. Las
 * sugerencias se dibujan a lápiz (punteado); nada se aplica hasta que quien organiza toca «Asignar».
 */
export function StrayPayments({ onChanged }: { onChanged: (pending: number) => void }) {
  const { reject } = useAdminSession();
  const [data, setData] = useState<{ pending: StrayPayment[]; resolved: StrayPayment[] } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const load = useCallback(() => {
    api
      .strays()
      .then((r) => {
        setData(r);
        onChanged(r.pending.length);
      })
      .catch((e: unknown) => {
        if (e instanceof ApiError && e.status === 401) reject();
        setError(e instanceof ApiError ? e.message : 'Sin conexión con el servidor.');
      });
  }, [onChanged, reject]);

  useEffect(() => {
    load();
    const timer = setInterval(load, 5000);
    return () => {
      clearInterval(timer);
    };
  }, [load]);

  const done = (message: string) => {
    setNotice(message);
    load();
  };

  return (
    <section className="strays" aria-labelledby="strays-title">
      <h1 id="strays-title">Pagos por revisar</h1>
      <p className="lead">
        Dinero que el banco ya confirmó pero que llegó sin el cobro de Cuadra: un QR viejo, una referencia mal escrita. Cuadra sugiere a quién pertenece;
        tú decides.
      </p>
      {notice && (
        <p className="notice" role="status">
          {notice}
        </p>
      )}
      {error && <ErrorBanner>{error}</ErrorBanner>}
      {data === null ? (
        <p role="status">Cargando…</p>
      ) : data.pending.length === 0 ? (
        <p className="empty-state">No hay pagos por revisar. Los que llegan con su referencia se concilian solos.</p>
      ) : (
        <ul className="stray-list">
          {data.pending.map((p) => (
            <li key={p.id}>
              <StrayCard payment={p} onDone={done} />
            </li>
          ))}
        </ul>
      )}

      {boot.simulator && <SimulateDeposit onSent={() => { setNotice('Pago enviado al simulador. Aparece aquí en unos segundos.'); setTimeout(load, 1200); }} />}

      {data && data.resolved.length > 0 && (
        <section aria-labelledby="resolved-title">
          <h2 id="resolved-title">Resueltos hace poco</h2>
          <ul className="deliveries">
            {data.resolved.map((p) => (
              <li key={p.id}>
                <strong>{p.amountLabel}</strong>
                {p.concept && ` «${p.concept}»`} · {p.status === 'assigned' ? `asignado ${p.resolution ?? ''}` : `descartado: ${p.resolution ?? ''}`}
              </li>
            ))}
          </ul>
        </section>
      )}
    </section>
  );
}

function StrayCard({ payment, onDone }: { payment: StrayPayment; onDone: (message: string) => void }) {
  const titleId = useId();
  const [suggestions, setSuggestions] = useState<MatchSuggestion[]>(payment.suggestions ?? []);
  const [picked, setPicked] = useState<string | null>(payment.suggestions?.[0]?.slotId ?? null);
  const [busy, setBusy] = useState<'muse' | 'assign' | 'dismiss' | null>(null);
  const [museNote, setMuseNote] = useState<string | null>(null);
  const [dismissing, setDismissing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const choice = suggestions.find((s) => s.slotId === picked) ?? null;

  const askMuse = async () => {
    setBusy('muse');
    setError(null);
    try {
      const r = await api.suggestStray(payment.id);
      setSuggestions(r.suggestions);
      setPicked(r.suggestions[0]?.slotId ?? null);
      setMuseNote(
        r.fellBack
          ? 'Muse no respondió; quedan las sugerencias por reglas.'
          : r.suggestions.length === 0
            ? 'Muse no encontró un cupo creíble. Si sabes de quién es, descártalo con una nota o espera a que se abra su cobro.'
            : 'Muse ordenó las sugerencias. Revisa la razón antes de asignar.',
      );
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudo pedir la sugerencia.');
    } finally {
      setBusy(null);
    }
  };

  const assign = async () => {
    if (!choice) return;
    if (!confirm(`¿Asignar ${payment.amountLabel} a ${choice.label} (${choice.poolTitle})? Se aplica como un pago confirmado.`)) return;
    setBusy('assign');
    setError(null);
    try {
      await api.assignStray(payment.id, choice.poolId, choice.slotId);
      onDone(`${payment.amountLabel} quedó en ${choice.label} de «${choice.poolTitle}».`);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudo asignar.');
      setBusy(null);
    }
  };

  const dismiss = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const note = String(new FormData(e.currentTarget).get('note') ?? '').trim();
    setBusy('dismiss');
    setError(null);
    try {
      await api.dismissStray(payment.id, note);
      onDone(`El pago de ${payment.amountLabel} quedó descartado con tu nota.`);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'No se pudo descartar.');
      setBusy(null);
    }
  };

  return (
    <article className="stray" aria-labelledby={titleId}>
      <header>
        <h2 id={titleId}>
          <span className="stray-amount">{payment.amountLabel}</span>
          <span className="hint block">
            Llegó el {new Date(payment.paidAt).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' })}
          </span>
        </h2>
        <p className="stray-reason">{payment.reason}</p>
      </header>
      <dl className="stray-facts">
        <div>
          <dt>Concepto que escribió quien pagó</dt>
          <dd>{payment.concept ? <q>{payment.concept}</q> : 'Sin concepto'}</dd>
        </div>
        <div>
          <dt>Referencia</dt>
          <dd>{payment.numRef ?? 'Sin referencia'}</dd>
        </div>
        {payment.trackingKey && (
          <div>
            <dt>Clave de rastreo</dt>
            <dd>{payment.trackingKey}</dd>
          </div>
        )}
      </dl>

      {suggestions.length > 0 ? (
        <fieldset className="suggestions">
          <legend>¿De quién es? Sugerencias</legend>
          {suggestions.map((s) => (
            <label key={s.slotId} className="suggestion">
              <input
                type="radio"
                name={`pick-${payment.id}`}
                value={s.slotId}
                checked={picked === s.slotId}
                onChange={() => {
                  setPicked(s.slotId);
                }}
              />
              <span>
                <strong>
                  {s.label}
                  {s.note && ` · ${s.note}`}
                </strong>
                <span className="hint block">
                  {s.poolTitle} · falta {money(s.remainingCents)}
                </span>
                <span className={`confidence confidence-${s.confidence}`}>
                  {confidenceNames[s.confidence]}
                  {s.source === 'muse' && ' · Muse'}
                </span>
                <ul className="reasons">
                  {s.reasons.map((r) => (
                    <li key={r}>{r}</li>
                  ))}
                </ul>
              </span>
            </label>
          ))}
        </fieldset>
      ) : (
        <p className="hint">Sin pistas claras en el concepto, la referencia ni el monto.</p>
      )}
      {museNote && (
        <p className="hint" role="status">
          {museNote}
        </p>
      )}
      {error && <ErrorBanner>{error}</ErrorBanner>}

      <div className="row">
        <button type="button" className="primary" disabled={!choice || busy !== null} onClick={() => void assign()}>
          {busy === 'assign' ? 'Asignando…' : choice ? `Asignar a ${choice.label}` : 'Elige una sugerencia'}
        </button>
        {boot.agent === 'muse' && (
          <button type="button" className="secondary" disabled={busy !== null} onClick={() => void askMuse()}>
            {busy === 'muse' ? 'Muse está revisando…' : 'Pedir sugerencia a Muse'}
          </button>
        )}
        <button
          type="button"
          className="link-button"
          aria-expanded={dismissing}
          onClick={() => {
            setDismissing((d) => !d);
          }}
        >
          No es de ninguna bolsa
        </button>
      </div>
      {dismissing && (
        <form className="inline-form" onSubmit={(e) => void dismiss(e)}>
          <div className="field">
            <label htmlFor={`note-${payment.id}`}>¿Qué pasó con este pago?</label>
            <input id={`note-${payment.id}`} name="note" required minLength={3} maxLength={140} placeholder="Era de otro negocio; lo devolví por SPEI" />
          </div>
          <button type="submit" className="secondary" disabled={busy !== null}>
            Descartar con esta nota
          </button>
        </form>
      )}
    </article>
  );
}

function SimulateDeposit({ onSent }: { onSent: () => void }) {
  const [error, setError] = useState<string | null>(null);
  const submit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const form = e.currentTarget;
    const f = new FormData(form);
    const concept = String(f.get('sim-concept') ?? '').trim();
    const numRef = String(f.get('sim-ref') ?? '').trim();
    try {
      await api.simulateDeposit({ amount: Number(f.get('sim-amount')), ...(concept ? { concept } : {}), ...(numRef ? { numRef } : {}) });
      form.reset();
      setError(null);
      onSent();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'No se pudo simular el pago.');
    }
  };
  return (
    <section className="simulator-box" aria-labelledby="sim-deposit-title">
      <h2 id="sim-deposit-title">Simular un pago sin referencia (demo)</h2>
      <p className="hint">Como si alguien pagara con un QR viejo impreso en la factura. Solo existe en modo simulador.</p>
      <form className="inline-form" onSubmit={(e) => void submit(e)}>
        <div className="field">
          <label htmlFor="sim-amount">Monto (pesos)</label>
          <input id="sim-amount" name="sim-amount" type="number" inputMode="decimal" min={1} step="0.01" required />
        </div>
        <div className="field">
          <label htmlFor="sim-concept">Concepto</label>
          <input id="sim-concept" name="sim-concept" maxLength={140} placeholder="pago fact 102 cafe raiz" />
        </div>
        <div className="field">
          <label htmlFor="sim-ref">Referencia (opcional)</label>
          <input id="sim-ref" name="sim-ref" inputMode="numeric" pattern="\d{1,7}" maxLength={7} />
        </div>
        <button type="submit" className="secondary">
          Simular pago
        </button>
      </form>
      {error && <ErrorBanner>{error}</ErrorBanner>}
    </section>
  );
}
