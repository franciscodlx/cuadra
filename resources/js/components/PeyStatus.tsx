import { useCallback, useEffect, useState } from 'react';
import { api, type PeyDiagnosis } from '../api';
import { needsAttention } from '../lib/pey';

/**
 * Qué le falta a la cuenta de Pey para cobrar (ADR 0013). Solo aparece si hay algo que hacer; las preguntas a Pey son
 * de solo lectura.
 */
export function PeyStatus() {
  const [diagnosis, setDiagnosis] = useState<PeyDiagnosis | null>(null);
  const [checking, setChecking] = useState(false);

  const check = useCallback(() => {
    setChecking(true);
    api
      .health()
      .then((h) => {
        setDiagnosis(h.diagnosis);
      })
      .catch(() => undefined)
      .finally(() => {
        setChecking(false);
      });
  }, []);

  useEffect(check, [check]);

  if (!diagnosis || !needsAttention(diagnosis)) return null;
  return (
    <section className="pey-status" aria-labelledby="pey-status-title" data-testid="pey-status" data-status={diagnosis.status}>
      <h2 id="pey-status-title">Tu cuenta de Pey</h2>
      <p>
        <strong>{diagnosis.title}</strong>
      </p>
      {diagnosis.steps.length > 0 && (
        <ol>
          {diagnosis.steps.map((s) => (
            <li key={s}>{s}</li>
          ))}
        </ol>
      )}
      <button type="button" className="secondary" onClick={check} disabled={checking}>
        {checking ? 'Revisando…' : 'Revisar otra vez'}
      </button>
    </section>
  );
}
