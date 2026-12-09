import { useEffect, useId, useState } from 'react';
import { api, ApiError, links, type PoolView } from '../api';
import { boot } from '../boot';
import { useAdminSession } from './AdminGate';
import { ErrorBanner } from './Layout';

const MAX = 600;

/**
 * 17. Tarjeta colectiva: Muse PROPONE la dedicatoria con los mensajes de quienes ya aportaron;
 * quien organiza la lee, la corrige y la guarda. Hasta guardar, nadie más la ve.
 */
export function CardEditor({ pool, onSaved }: { pool: PoolView; onSaved: () => void }) {
  const { reject } = useAdminSession();
  const [text, setText] = useState(pool.dedication ?? '');
  const [saved, setSaved] = useState(pool.dedication ?? '');
  const [busy, setBusy] = useState<'draft' | 'save' | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const hintId = useId();
  const paid = pool.slots.filter((s) => s.status === 'paid').length;

  // Si otra pestaña guarda la dedicatoria, la mostramos (sin pisar lo que se está escribiendo).
  useEffect(() => {
    if (pool.dedication !== null && pool.dedication !== saved && text === saved) {
      setText(pool.dedication);
      setSaved(pool.dedication);
    }
  }, [pool.dedication, saved, text]);

  const run = async (kind: 'draft' | 'save') => {
    setBusy(kind);
    setError(null);
    setNotice(null);
    try {
      if (kind === 'draft') {
        const r = await api.draftDedication(pool.id);
        setText(r.text);
        setNotice(
          r.fellBack
            ? 'Muse no respondió; te dejamos una dedicatoria sencilla. Revísala y guárdala.'
            : `${r.source === 'muse' ? 'Muse' : 'El asistente'} propuso la dedicatoria. Revísala y guárdala cuando te guste.`,
        );
      } else {
        const r = await api.dedicate(pool.id, text);
        setSaved(r.dedication);
        setNotice('Dedicatoria guardada: ya aparece en la tarjeta.');
        onSaved();
      }
    } catch (e) {
      if (e instanceof ApiError && e.status === 401) reject();
      setError(e instanceof ApiError ? e.message : 'No se pudo completar la acción.');
    } finally {
      setBusy(null);
    }
  };

  return (
    <section className="card-editor" aria-labelledby="card-title">
      <h2 id="card-title">Tarjeta colectiva</h2>
      <p className="hint" id={hintId}>
        {paid === 0
          ? 'Cuando alguien aporte, su nombre y su mensaje llegan a la tarjeta. Entonces puedes pedir la dedicatoria.'
          : `${boot.agent === 'muse' ? 'Muse' : 'El asistente'} escribe la dedicatoria con los mensajes de ${paid === 1 ? 'quien ya aportó' : `las ${paid} personas que ya aportaron`}. Tú la revisas antes de que se vea.`}
      </p>
      <div className="field">
        <label htmlFor="dedication">Dedicatoria</label>
        <textarea
          id="dedication"
          rows={4}
          maxLength={MAX}
          value={text}
          aria-describedby={hintId}
          onChange={(e) => {
            setText(e.target.value);
          }}
        />
        <span className="hint">
          {text.length} de {MAX} caracteres{text !== saved && saved !== '' ? ' · sin guardar' : ''}
        </span>
      </div>
      <div className="row">
        <button type="button" className="secondary" disabled={paid === 0 || busy !== null} onClick={() => void run('draft')}>
          {busy === 'draft' ? 'Escribiendo…' : `Que ${boot.agent === 'muse' ? 'Muse' : 'el asistente'} la proponga`}
        </button>
        <button type="button" className="primary" disabled={text.trim() === '' || text === saved || busy !== null} onClick={() => void run('save')}>
          {busy === 'save' ? 'Guardando…' : 'Guardar dedicatoria'}
        </button>
        <a href={links.card(pool.id)} target="_blank" rel="noopener">
          Ver la tarjeta
        </a>
      </div>
      {notice && (
        <p className="notice" role="status">
          {notice}
        </p>
      )}
      {error && <ErrorBanner>{error}</ErrorBanner>}
    </section>
  );
}
