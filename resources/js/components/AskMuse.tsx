import { type ChangeEvent, type FormEvent, useId, useRef, useState } from 'react';
import { api, ApiError, type AgentResult, type AgentTurn, type PoolView, type Proposal } from '../api';
import { boot } from '../boot';
import { proposalFacts, toOpenInput } from '../lib/draft';
import { money } from '../lib/format';
import { shrinkPhoto } from '../lib/photo';
import { useAdminSession } from './AdminGate';
import { Announcer } from './Announcer';
import { ErrorBanner } from './Layout';

const PREVIEW_ROWS = 12;

/**
 * Muse como agente (ADR 0008): quien organiza describe la bolsa o sube la foto del ticket, Muse
 * usa herramientas en el servidor y regresa un BORRADOR. Nada existe ni cobra hasta que la persona
 * toca «Abrir esta bolsa», que usa el mismo endpoint que el formulario.
 */
export function AskMuse({ onOpened, onAdjust }: { onOpened: (p: PoolView) => void; onAdjust: (p: Proposal) => void }) {
  const { reject } = useAdminSession();
  const [turns, setTurns] = useState<AgentTurn[]>([]);
  const [result, setResult] = useState<AgentResult | null>(null);
  const [proposal, setProposal] = useState<Proposal | null>(null);
  const [photo, setPhoto] = useState<{ url: string; name: string } | null>(null);
  const [busy, setBusy] = useState<'asking' | 'opening' | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [announcement, setAnnouncement] = useState<string | null>(null);
  const textRef = useRef<HTMLTextAreaElement>(null);
  const fileRef = useRef<HTMLInputElement>(null);
  const hintId = useId();

  const fail = (e: unknown, fallback: string) => {
    if (e instanceof ApiError && e.status === 401) reject();
    setError(e instanceof ApiError || e instanceof Error ? e.message : fallback);
  };

  const pickPhoto = async (e: ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    setError(null);
    try {
      setPhoto({ url: await shrinkPhoto(file), name: file.name });
    } catch (err) {
      fail(err, 'No pudimos abrir esa foto.');
    }
  };

  const clearPhoto = () => {
    setPhoto(null);
    if (fileRef.current) fileRef.current.value = '';
  };

  const ask = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const text = (textRef.current?.value ?? '').trim();
    if (!text && !photo) {
      setError('Cuéntale a Muse qué quieres cobrar o sube la foto del ticket.');
      textRef.current?.focus();
      return;
    }
    setBusy('asking');
    setError(null);
    try {
      const r = await api.assist({ ...(text ? { text } : {}), ...(photo ? { photo: photo.url } : {}), history: turns });
      const said = [text, photo ? '(foto del ticket)' : ''].filter(Boolean).join(' ');
      setTurns((t) => [...t, { role: 'user' as const, text: said }, { role: 'assistant' as const, text: r.reply }].slice(-12));
      setResult(r);
      if (r.proposal) setProposal(r.proposal);
      setAnnouncement(r.proposal ? `${r.reply} El borrador está abajo.` : r.reply);
      if (textRef.current) textRef.current.value = '';
      clearPhoto();
    } catch (err) {
      fail(err, 'Muse no pudo responder.');
    } finally {
      setBusy(null);
    }
  };

  const open = async () => {
    if (!proposal) return;
    setBusy('opening');
    setError(null);
    try {
      onOpened(await api.open(toOpenInput(proposal)));
    } catch (err) {
      fail(err, 'No se pudo abrir la bolsa.');
      setBusy(null);
    }
  };

  const restart = () => {
    setTurns([]);
    setResult(null);
    setProposal(null);
    setError(null);
    textRef.current?.focus();
  };

  return (
    <section className="ask-muse" aria-labelledby="muse-title">
      <h2 id="muse-title">Pídeselo a Muse</h2>
      <p className="hint" id={hintId}>
        {boot.agent === 'muse'
          ? 'Escribe lo que vas a cobrar como se lo dirías a alguien, o sube la foto del ticket. Muse arma un borrador; tú decides si se abre.'
          : 'Sin conexión a Muse: entiendo frases sencillas como «Cena de $1,200 entre Ana, Luis y Sofi». Con Muse también leo fotos de tickets.'}
      </p>

      {turns.length > 0 && (
        <ol className="chat" aria-label="Conversación con Muse">
          {turns.map((t, i) => (
            <li key={i} className={`turn turn-${t.role}`}>
              <span className="visually-hidden">{t.role === 'user' ? 'Tú:' : 'Muse:'}</span>
              {t.text}
            </li>
          ))}
        </ol>
      )}

      <form className="muse-form" onSubmit={(e) => void ask(e)} aria-describedby={hintId}>
        <div className="field">
          <label htmlFor="muse-text">{turns.length ? 'Tu respuesta' : '¿Qué vas a cobrar?'}</label>
          <textarea
            id="muse-text"
            ref={textRef}
            rows={3}
            maxLength={2000}
            placeholder="Cena del viernes: $1,240 entre Ana, Luis y Sofi, con 10 % de propina"
            onKeyDown={(e) => {
              if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) e.currentTarget.form?.requestSubmit();
            }}
          />
        </div>
        <div className="row">
          <label className="button secondary photo-button">
            {photo ? 'Cambiar foto' : 'Subir foto del ticket'}
            <input ref={fileRef} type="file" accept="image/*" capture="environment" className="visually-hidden" onChange={(e) => void pickPhoto(e)} />
          </label>
          {photo && (
            <span className="photo-chip">
              <img src={photo.url} alt="" width={40} height={40} />
              <span>{photo.name}</span>
              <button type="button" className="link-button" onClick={clearPhoto} aria-label={`Quitar la foto ${photo.name}`}>
                Quitar
              </button>
            </span>
          )}
          <button type="submit" className="primary" disabled={busy !== null}>
            {busy === 'asking' ? 'Muse está pensando…' : turns.length ? 'Responder' : 'Pedir borrador'}
          </button>
        </div>
        {busy === 'asking' && (
          <p role="status" className="hint">
            Muse está leyendo tu pedido{photo ? ' y la foto' : ''}. Puede tardar unos segundos.
          </p>
        )}
      </form>

      {error && <ErrorBanner>{error}</ErrorBanner>}
      {result?.fellBack && (
        <p className="hint" data-testid="fellback">
          Muse no respondió a tiempo; contestó el asistente sin conexión.
        </p>
      )}
      {/* La respuesta ya se ve en la conversación: el aviso solo es para lectores de pantalla. */}
      <div className="visually-hidden">
        <Announcer message={announcement} />
      </div>

      {proposal && (
        <article className="draft" aria-labelledby="draft-title" data-testid="draft">
          <p className="draft-tag">Borrador: todavía no existe ni cobra</p>
          <h3 id="draft-title">{proposal.title}</h3>
          {proposal.description && <p>{proposal.description}</p>}
          <dl className="facts">
            {proposalFacts(proposal).map((f) => (
              <div key={f.label}>
                <dt>{f.label}</dt>
                <dd>{f.value}</dd>
              </div>
            ))}
          </dl>
          {(proposal.preview?.length ?? 0) > 0 && (
            <ul className="draft-rows" aria-label="Cupos del borrador">
              {proposal.preview?.slice(0, PREVIEW_ROWS).map((r, i) => (
                <li key={i}>
                  <span>{r.name}</span>
                  <span className="num">{money(Math.round(r.amount * 100))}</span>
                </li>
              ))}
              {(proposal.preview?.length ?? 0) > PREVIEW_ROWS && <li className="hint">y {(proposal.preview?.length ?? 0) - PREVIEW_ROWS} más</li>}
            </ul>
          )}
          {result && result.steps.length > 0 && (
            <details className="steps">
              <summary>Cómo lo armó ({result.steps.length === 1 ? '1 paso' : `${result.steps.length} pasos`})</summary>
              <ol>
                {result.steps.map((s, i) => (
                  <li key={i} className={s.ok ? undefined : 'step-retry'}>
                    {s.summary}
                  </li>
                ))}
              </ol>
            </details>
          )}
          <div className="row">
            <button type="button" className="primary" onClick={() => void open()} disabled={busy !== null}>
              {busy === 'opening' ? 'Abriendo…' : 'Abrir esta bolsa'}
            </button>
            <button
              type="button"
              className="secondary"
              onClick={() => {
                onAdjust(proposal);
              }}
            >
              Ajustarla en el formulario
            </button>
            <button type="button" className="link-button" onClick={restart}>
              Empezar de nuevo
            </button>
          </div>
        </article>
      )}
    </section>
  );
}
