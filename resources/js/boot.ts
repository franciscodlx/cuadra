/** Configuración que el servidor inyecta en la página (ver PageController). */
export interface Realtime {
  key: string;
  host: string;
  port: number;
  scheme: 'http' | 'https';
}

export type PageName = 'home' | 'organizer' | 'pool' | 'table' | 'counter' | 'card';

export interface Boot {
  page: PageName;
  poolId: string | null;
  slotId: string | null;
  simulator: boolean;
  holdMinutes: number;
  realtime: Realtime | null;
  /** muse: el agente usa Muse (lee fotos) · scripted: asistente sin red. */
  agent: 'muse' | 'scripted';
  /** false mientras Pey no active CoDi en la cuenta: solo se cobra con tarjeta (ADR 0012). */
  codi: boolean;
}

const fallback: Boot = { page: 'home', poolId: null, slotId: null, simulator: false, holdMinutes: 10, realtime: null, agent: 'scripted', codi: true };

function read(): Boot {
  const el = typeof document === 'undefined' ? null : document.getElementById('cuadra-boot');
  if (!el?.textContent) return fallback;
  try {
    return { ...fallback, ...(JSON.parse(el.textContent) as Partial<Boot>) };
  } catch {
    return fallback;
  }
}

export const boot: Boot = read();
