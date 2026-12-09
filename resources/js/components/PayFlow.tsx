import { useEffect, useRef, useState } from 'react';
import { api, ApiError, type Channel, type PaymentStatus, type PaymentTicket } from '../api';
import { boot } from '../boot';
import { countdown, money, phoneDigits } from '../lib/format';
import { channelsFor, outcomeOf, type PaymentOutcome } from '../lib/payment';
import { useNow } from '../lib/use-now';
import { ErrorBanner } from './Layout';
import { Qr } from './Qr';

const channels: { value: Channel; label: string; hint: string }[] = [
  { value: 'push', label: 'Aviso en la app de mi banco', hint: 'Te llega una notificación CoDi; solo la aceptas.' },
  { value: 'qr', label: 'Código QR', hint: 'Lo escaneas desde tu app bancaria.' },
  { value: 'link', label: 'Tarjeta', hint: 'Pagas en la página segura de Pey.' },
];

/** El canal y el celular, dentro del formulario de cada tipo de bolsa. */
export function ChannelFields({
  channel,
  onChannel,
  codi,
}: {
  channel: Channel;
  onChannel: (c: Channel) => void;
  codi: boolean;
}) {
  const offered = channels.filter((c) => channelsFor(codi).includes(c.value));
  return (
    <>
      <fieldset className="choices">
        <legend>¿Cómo quieres pagar?</legend>
        {!codi && (
          <p className="hint" data-testid="codi-off">
            Por ahora se paga con tarjeta. El pago con CoDi desde tu app bancaria se activa pronto.
          </p>
        )}
        {offered.map((c) => (
          <label key={c.value} className="choice">
            <input
              type="radio"
              name="channel"
              value={c.value}
              checked={channel === c.value}
              onChange={() => {
                onChannel(c.value);
              }}
            />
            <span>
              <strong>{c.label}</strong>
              <span className="hint">{c.hint}</span>
            </span>
          </label>
        ))}
      </fieldset>
      {channel === 'push' && (
        <div className="field">
          <label htmlFor="phone">Tu celular (10 dígitos)</label>
          <input
            id="phone"
            name="phone"
            type="tel"
            inputMode="tel"
            autoComplete="tel-national"
            required
            pattern="[\s\-\+\d]{10,16}"
            data-error="phone-error"
          />
          <span id="phone-error" className="error-msg">
            Escribe un celular de 10 dígitos.
          </span>
        </div>
      )}
    </>
  );
}

/** Lee el celular del formulario; null si no aplica o no es válido (el formulario ya lo marcó). */
export function phoneFrom(form: FormData, channel: Channel): string | null | undefined {
  if (channel !== 'push') return undefined;
  return phoneDigits(String(form.get('phone') ?? ''));
}

const remember = (poolId: string) => `cuadra.pago.${poolId}`;
export const pendingPayment = {
  get: (poolId: string): string | null =>
    new URLSearchParams(location.search).get('pago') ?? sessionStorage.getItem(remember(poolId)),
  set: (poolId: string, id: string) => {
    sessionStorage.setItem(remember(poolId), id);
  },
  clear: (poolId: string) => {
    sessionStorage.removeItem(remember(poolId));
    const url = new URL(location.href);
    if (url.searchParams.has('pago')) {
      url.searchParams.delete('pago');
      history.replaceState(null, '', url);
    }
  },
};

/**
 * Después de pedir el cobro: el QR, el aviso al celular o la liga de tarjeta, y la espera.
 * Lo que decide es el servidor (el cupo pagado), nunca el navegador: se pregunta cada 1.5 s.
 */
export function PaymentWaiting({
  poolId,
  paymentRequestId,
  ticket,
  onFinish,
}: {
  poolId: string;
  paymentRequestId: string;
  ticket: PaymentTicket | null;
  onFinish: () => void;
}) {
  const [status, setStatus] = useState<PaymentStatus | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [simulating, setSimulating] = useState(false);
  const now = useNow(1000);
  const heading = useRef<HTMLHeadingElement>(null);
  const outcome: PaymentOutcome | null = status ? outcomeOf(status, now) : null;

  useEffect(() => {
    let alive = true;
    const ask = async () => {
      try {
        const s = await api.payment(paymentRequestId);
        if (alive) {
          setStatus(s);
          setError(null);
        }
      } catch (e) {
        if (alive) setError(e instanceof ApiError ? e.message : 'Sin conexión. Reintentando…');
      }
    };
    void ask();
    const id = setInterval(() => void ask(), 1500);
    return () => {
      alive = false;
      clearInterval(id);
    };
  }, [paymentRequestId]);

  useEffect(() => {
    heading.current?.focus();
  }, [outcome]);

  const simulate = async () => {
    setSimulating(true);
    try {
      await api.simulatePayment(paymentRequestId);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudo simular el pago.');
    } finally {
      setSimulating(false);
    }
  };

  const finish = () => {
    pendingPayment.clear(poolId);
    onFinish();
  };

  if (outcome === 'confirmed' && status) {
    return (
      <section className="result result-ok" aria-labelledby="result-title" data-testid="result">
        <div className="stamp" aria-hidden="true">
          ✓
        </div>
        <h2 id="result-title" ref={heading} tabIndex={-1}>
          ¡Quedó! Tu pago está confirmado
        </h2>
        <p>
          {status.slot.label}: {money(status.slot.paidCents)} confirmados por tu banco.
        </p>
        <button type="button" className="secondary" onClick={finish}>
          Volver a la bolsa
        </button>
      </section>
    );
  }
  if (outcome === 'refund' && status) {
    return (
      <section className="result result-warn" aria-labelledby="result-title" data-testid="result">
        <h2 id="result-title" ref={heading} tabIndex={-1}>
          Tu pago llegó cuando ya no había lugar
        </h2>
        <p>
          Recibimos {money(status.slot.paidCents)} pero el último lugar ya era de alguien más. Quien organiza ya lo ve
          como «por devolver» y te lo regresa.
        </p>
        <button type="button" className="secondary" onClick={finish}>
          Volver a la bolsa
        </button>
      </section>
    );
  }
  if (outcome === 'expired') {
    return (
      <section className="result result-warn" aria-labelledby="result-title" data-testid="result">
        <h2 id="result-title" ref={heading} tabIndex={-1}>
          Se venció el tiempo para pagar
        </h2>
        <p>No se cobró nada. Si todavía hay lugar, puedes intentarlo otra vez.</p>
        <button type="button" className="primary" onClick={finish}>
          Intentar otra vez
        </button>
      </section>
    );
  }

  const channel = ticket?.channel ?? status?.channel;
  const until = ticket?.slot.heldUntil ?? ticket?.expiresAt ?? status?.expiresAt ?? null;
  const amount = ticket?.amountCents ?? status?.amountCents ?? 0;
  const title =
    outcome === 'partial'
      ? 'Llegó un abono; falta el resto'
      : channel === 'CODI_PUSH'
        ? 'Revisa la app de tu banco'
        : channel === 'LINK'
          ? 'Paga con tu tarjeta'
          : 'Escanea con tu app bancaria';

  return (
    <section className="waiting" aria-labelledby="waiting-title" data-testid="waiting">
      <h2 id="waiting-title" ref={heading} tabIndex={-1}>
        {title}
      </h2>
      <p className="amount-line">
        <span className="amount">{money(outcome === 'partial' && status ? status.slot.remainingCents : amount)}</span>
        {ticket && <span className="ref">Referencia {ticket.numRef}</span>}
      </p>
      {channel === 'CODI_PUSH' && ticket?.phone && (
        <p>Mandamos el cobro CoDi al celular {ticket.phone}. Acéptalo en tu app y aquí se confirma solo.</p>
      )}
      {channel === 'CODI_QR' && ticket?.qrString && (
        <div className="qr-box">
          <Qr value={ticket.qrString} label={`Código QR CoDi por ${money(amount)}`} />
          <p className="hint">Si estás en el mismo celular, toma captura y ábrela desde tu app bancaria.</p>
        </div>
      )}
      {channel === 'LINK' && ticket?.paymentUrl && (
        <p>
          <a className="button primary" href={ticket.paymentUrl}>
            Ir a pagar {money(amount)} con tarjeta
          </a>
        </p>
      )}
      {until && (
        <p className="hold" data-testid="hold">
          {ticket?.slot.heldUntil ? 'Tu lugar está apartado' : 'El cobro vence'} en{' '}
          <strong>
            <time dateTime={until}>{countdown(until, now)}</time>
          </strong>{' '}
          min.
        </p>
      )}
      <p className="pulse" role="status">
        Esperando la confirmación del banco…
      </p>
      {error && <ErrorBanner>{error}</ErrorBanner>}
      {boot.simulator && (
        <button type="button" className="sim" onClick={() => void simulate()} disabled={simulating}>
          Simular pago del banco (demo)
        </button>
      )}
      <button type="button" className="link-button" onClick={finish}>
        Cancelar y volver
      </button>
    </section>
  );
}
