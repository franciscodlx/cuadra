import { type FormEvent, type ReactNode, createContext, useContext, useMemo, useState } from 'react';
import { session } from '../api';
import { Layout } from './Layout';

const AdminSession = createContext<{ reject: () => void }>({ reject: () => undefined });
export const useAdminSession = () => useContext(AdminSession);

/**
 * Pide el token del operador una vez por pestaña (sessionStorage). Si el servidor lo rechaza (401)
 * las pantallas llaman a reject() y se vuelve aquí con el motivo.
 */
export function AdminGate({ children }: { children: ReactNode }) {
  const [token, setToken] = useState(session.token());
  const [rejected, setRejected] = useState(false);
  const value = useMemo(
    () => ({
      reject: () => {
        session.clear();
        setToken(null);
        setRejected(true);
      },
    }),
    [],
  );

  if (token) return <AdminSession value={value}>{children}</AdminSession>;

  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const entered = String(new FormData(e.currentTarget).get('token') ?? '').trim();
    if (entered) {
      session.save(entered);
      setRejected(false);
      setToken(entered);
    }
  };
  return (
    <Layout>
    <section className="gate" aria-labelledby="gate-title">
      <h1 id="gate-title">Entrar como organizador</h1>
      {rejected && (
        <p className="error-banner" role="alert">
          Ese token no coincide con el del servidor. Revisa ADMIN_TOKEN en el .env y vuelve a intentarlo.
        </p>
      )}
      <form onSubmit={onSubmit}>
        <div className="field">
          <label htmlFor="token">Token del organizador</label>
          <span id="token-hint" className="hint">
            Es el ADMIN_TOKEN del .env del servidor. Solo se guarda en esta pestaña.
          </span>
          <input
            id="token"
            name="token"
            type="password"
            autoComplete="current-password"
            required
            aria-describedby="token-hint"
            data-error="token-error"
          />
          <span id="token-error" className="error-msg">
            Escribe el token del organizador.
          </span>
        </div>
        <button className="primary" type="submit">
          Entrar
        </button>
      </form>
    </section>
    </Layout>
  );
}
