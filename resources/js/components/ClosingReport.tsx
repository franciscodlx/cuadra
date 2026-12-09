import { useState } from 'react';
import { api, ApiError, type ClosingReport as Report } from '../api';
import { chargeSourceNames } from '../lib/csv';
import { money, slotStatusNames } from '../lib/format';
import { ErrorBanner } from './Layout';

/**
 * Reporte de cierre (ADR 0010): lo que dijo el banco contra lo que tienen los cupos. Si no cuadra, lo dice.
 */
export function ClosingReport({ poolId, version }: { poolId: string; version: number }) {
  const [report, setReport] = useState<Report | null>(null);
  const [loadedAt, setLoadedAt] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const stale = report !== null && loadedAt !== version;

  const load = async () => {
    setBusy(true);
    setError(null);
    try {
      setReport(await api.report(poolId));
      setLoadedAt(version);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudo armar el reporte.');
    } finally {
      setBusy(false);
    }
  };

  const download = async () => {
    try {
      const { blob, filename } = await api.reportCsv(poolId);
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = filename;
      a.click();
      setTimeout(() => {
        URL.revokeObjectURL(url);
      }, 1000);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudo descargar el CSV.');
    }
  };

  return (
    <section className="closing" aria-labelledby="closing-title">
      <h2 id="closing-title">Cierre</h2>
      <div className="row no-print">
        <button type="button" className="secondary" disabled={busy} onClick={() => void load()}>
          {busy ? 'Armando el reporte…' : report ? 'Actualizar el reporte' : 'Ver el reporte de cierre'}
        </button>
        <button type="button" className="secondary" onClick={() => void download()}>
          Descargar CSV
        </button>
        {report && (
          <button
            type="button"
            className="link-button"
            onClick={() => {
              print();
            }}
          >
            Imprimir
          </button>
        )}
      </div>
      {error && <ErrorBanner>{error}</ErrorBanner>}
      {stale && <p className="hint">Llegaron cambios desde que lo armaste: actualízalo.</p>}
      {report && (
        <div className="report" data-testid="closing-report">
          <ul className="checks">
            {report.checks.map((c) => (
              <li key={c.label} className={c.ok ? 'check-ok' : 'check-ko'}>
                <span aria-hidden="true">{c.ok ? '✓' : '✗'}</span> {c.label}
              </li>
            ))}
          </ul>
          <dl className="report-totals">
            <div>
              <dt>Cobrado según Pey</dt>
              <dd>{money(report.totals.collectedCents)}</dd>
            </div>
            <div>
              <dt>Por cobrar</dt>
              <dd>{money(report.totals.outstandingCents)}</dd>
            </div>
            <div>
              <dt>Por devolver</dt>
              <dd>{money(report.totals.refundPendingCents)}</dd>
            </div>
            <div>
              <dt>Devuelto</dt>
              <dd>{money(report.totals.refundSettledCents)}</dd>
            </div>
            <div>
              <dt>Te quedas con</dt>
              <dd>{money(report.totals.keptCents)}</dd>
            </div>
          </dl>
          <div className="table-wrap" tabIndex={0} role="region" aria-label="Detalle del cierre">
            <table className="slots">
              <caption className="visually-hidden">Cupos con sus cargos de Pey</caption>
              <thead>
                <tr>
                  <th scope="col">Quién</th>
                  <th scope="col">Estado</th>
                  <th scope="col" className="num">
                    Pagado
                  </th>
                  <th scope="col" className="num">
                    Falta
                  </th>
                  <th scope="col">Cargos de Pey</th>
                </tr>
              </thead>
              <tbody>
                {report.rows.map((r) => (
                  <tr key={r.slotId}>
                    <th scope="row">
                      {r.label}
                      {r.note && <span className="hint block">{r.note}</span>}
                    </th>
                    <td>
                      {slotStatusNames[r.status]}
                      {r.refundCents > 0 && <span className="hint block">{r.refundedAt ? `Devuelto ${money(r.refundCents)}` : `Devolver ${money(r.refundCents)}`}</span>}
                    </td>
                    <td className="num">{money(r.paidCents)}</td>
                    <td className="num">{money(r.outstandingCents)}</td>
                    <td>
                      {r.charges.length === 0
                        ? '—'
                        : r.charges.map((c) => (
                            <span key={c.transactionId} className="block">
                              {money(c.amountCents)} · {chargeSourceNames[c.source]}
                            </span>
                          ))}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <p className="hint">Generado el {new Date(report.generatedAt).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' })}</p>
        </div>
      )}
    </section>
  );
}
