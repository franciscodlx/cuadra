import type { ReactNode } from 'react';
import type { Connection } from '../lib/live';

/** Encabezado común + <main id="contenido"> (destino del enlace «Saltar al contenido»). */
export function Layout({
  children,
  connection,
  variant = 'page',
  aside,
}: {
  children: ReactNode;
  connection?: Connection;
  variant?: 'page' | 'wide' | 'stage';
  aside?: ReactNode;
}) {
  return (
    <>
      <header className="topbar">
        <a className="brand" href="/">
          <Logo /> Cuadra
        </a>
        {aside}
        {connection && <ConnectionBadge connection={connection} />}
      </header>
      <main id="contenido" tabIndex={-1} className={`main-${variant}`}>
        {children}
      </main>
    </>
  );
}

export function Logo() {
  return (
    <svg className="logo" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
      <rect x="1" y="1" width="6" height="6" />
      <rect x="9" y="1" width="6" height="6" />
      <rect x="1" y="9" width="6" height="6" />
      <rect className="logo-open" x="9.5" y="9.5" width="5" height="5" />
    </svg>
  );
}

/** Estado de la conexión en texto (no solo color). */
export function ConnectionBadge({ connection }: { connection: Connection }) {
  const label = { live: 'En vivo', polling: 'Actualizando cada 2 s', connecting: 'Conectando…' }[connection];
  return (
    <span className={`conn conn-${connection}`} data-testid="connection">
      <span aria-hidden="true" className="dot" /> {label}
    </span>
  );
}

export function ErrorBanner({ children }: { children: ReactNode }) {
  return (
    <p className="error-banner" role="alert">
      {children}
    </p>
  );
}
