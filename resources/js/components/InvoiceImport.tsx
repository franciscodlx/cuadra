import { type ChangeEvent, useId, useState } from 'react';
import { api, ApiError, type InvoicePreview, type InvoiceRow } from '../api';
import { decodeCsv, MAX_CSV_BYTES } from '../lib/csv';
import { money } from '../lib/format';
import { ErrorBanner } from './Layout';

/**
 * Importar facturas desde un CSV (ADR 0010). Primero una vista previa (el servidor lee el archivo sin
 * escribir nada) y luego quien organiza confirma. Sirve para llenar el formulario o para agregar a una
 * cobranza abierta.
 */
export function InvoiceImport({ action, onConfirm }: { action: (n: number) => string; onConfirm: (rows: InvoiceRow[]) => Promise<void> | void }) {
  const inputId = useId();
  const hintId = useId();
  const [preview, setPreview] = useState<InvoicePreview | null>(null);
  const [fileName, setFileName] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const read = async (e: ChangeEvent<HTMLInputElement>) => {
    const file = e.currentTarget.files?.[0];
    setPreview(null);
    setError(null);
    if (!file) return;
    if (file.size > MAX_CSV_BYTES) {
      setError('El archivo pesa más de 200 KB. Divide la lista en varios archivos.');
      return;
    }
    setFileName(file.name);
    setBusy(true);
    try {
      setPreview(await api.parseInvoices(decodeCsv(await file.arrayBuffer())));
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'No se pudo leer el archivo.');
    } finally {
      setBusy(false);
    }
  };

  const confirm = async () => {
    if (!preview) return;
    setBusy(true);
    setError(null);
    try {
      await onConfirm(preview.rows);
      setPreview(null);
      setFileName(null);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'No se pudieron agregar las facturas.');
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="csv-import">
      <div className="field">
        <label htmlFor={inputId}>Importar facturas desde un archivo CSV</label>
        <span id={hintId} className="hint">
          De Excel o de tu sistema de facturación: con columnas Folio, Cliente y Monto (en cualquier orden), o sin encabezados en ese orden.
        </span>
        <input id={inputId} type="file" accept=".csv,.txt,text/csv,text/plain" aria-describedby={hintId} onChange={(e) => void read(e)} />
      </div>
      {busy && !preview && <p role="status">Leyendo {fileName}…</p>}
      {error && <ErrorBanner>{error}</ErrorBanner>}
      {preview && (
        <div className="csv-preview" role="region" aria-label={`Vista previa de ${fileName ?? 'el archivo'}`}>
          <p role="status">
            <strong>
              {preview.rows.length === 1 ? '1 factura lista' : `${preview.rows.length} facturas listas`}
            </strong>
            {preview.errors.length > 0 && ` · ${preview.errors.length === 1 ? '1 renglón' : `${preview.errors.length} renglones`} con problemas`}
          </p>
          {preview.rows.length > 0 && (
            <div className="table-wrap" tabIndex={0} role="region" aria-label="Facturas del archivo">
              <table className="slots">
                <thead>
                  <tr>
                    <th scope="col">Folio</th>
                    <th scope="col">Cliente</th>
                    <th scope="col" className="num">
                      Monto
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {preview.rows.slice(0, 8).map((r) => (
                    <tr key={r.folio}>
                      <th scope="row">{r.folio}</th>
                      <td>{r.customer ?? '—'}</td>
                      <td className="num">{money(Math.round(r.amount * 100))}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
              {preview.rows.length > 8 && <p className="hint">…y {preview.rows.length - 8} más.</p>}
            </div>
          )}
          {preview.errors.length > 0 && (
            <ul className="csv-errors">
              {preview.errors.map((e) => (
                <li key={`${e.line}-${e.message}`}>
                  Renglón {e.line}: {e.message}
                </li>
              ))}
            </ul>
          )}
          <div className="row">
            <button type="button" className="primary" disabled={busy || preview.rows.length === 0} onClick={() => void confirm()}>
              {action(preview.rows.length)}
            </button>
            <button
              type="button"
              className="link-button"
              onClick={() => {
                setPreview(null);
                setFileName(null);
              }}
            >
              Cancelar
            </button>
          </div>
        </div>
      )}
    </div>
  );
}
