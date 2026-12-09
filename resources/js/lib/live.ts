import Pusher from 'pusher-js';
import { useCallback, useEffect, useRef, useState } from 'react';
import { api, ApiError, type PoolEvent, type PoolView } from '../api';
import { boot } from '../boot';

export type Connection = 'connecting' | 'live' | 'polling';

const POLL_MS = 2000;
const SAFETY_POLL_MS = 15000;

let client: Pusher | null = null;
function realtimeClient(): Pusher | null {
  const rt = boot.realtime;
  if (!rt) return null;
  client ??= new Pusher(rt.key, {
    cluster: '',
    wsHost: rt.host,
    wsPort: rt.port,
    wssPort: rt.port,
    forceTLS: rt.scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    disableStats: true,
  });
  return client;
}

/**
 * La bolsa en vivo. Cada hecho trae número de secuencia (bitácora pool_events):
 * - por WebSocket (Reverb, canal bolsa.{id}) cuando hay conexión;
 * - sondeando /events?after=N cada 2 s cuando no (y cada 15 s aunque haya, por si se perdió uno).
 * Ambos caminos pasan por ingest(), que descarta repetidos por secuencia.
 * Tras cada hecho se vuelve a pedir la vista (la fuente de verdad es el servidor).
 *
 * `load` permite que el organizador use su vista completa (/admin) con el mismo mecanismo.
 */
export function usePoolLive(
  poolId: string,
  options: { load?: (poolId: string) => Promise<PoolView>; onEvent?: (e: PoolEvent) => void; onError?: (e: ApiError) => void } = {},
) {
  const [pool, setPool] = useState<PoolView | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [connection, setConnection] = useState<Connection>(boot.realtime ? 'connecting' : 'polling');
  const sequence = useRef(-1);
  const opts = useRef(options);
  const refreshTimer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

  useEffect(() => {
    opts.current = options;
  });

  const refresh = useCallback(async () => {
    try {
      const view = await (opts.current.load ?? api.pool)(poolId);
      if (sequence.current < 0) sequence.current = view.lastSequence;
      setPool(view);
      setError(null);
    } catch (e) {
      if (e instanceof ApiError) opts.current.onError?.(e);
      setError(e instanceof ApiError ? e.message : 'Sin conexión con el servidor. Reintentando…');
    }
  }, [poolId]);

  const scheduleRefresh = useCallback(() => {
    clearTimeout(refreshTimer.current);
    refreshTimer.current = setTimeout(() => void refresh(), 120);
  }, [refresh]);

  const ingest = useCallback(
    (events: PoolEvent[]) => {
      if (sequence.current < 0) {
        scheduleRefresh();
        return;
      }
      let fresh = false;
      for (const e of [...events].sort((x, y) => x.sequence - y.sequence)) {
        if (e.sequence <= sequence.current) continue;
        sequence.current = e.sequence;
        fresh = true;
        opts.current.onEvent?.(e);
      }
      if (fresh) scheduleRefresh();
    },
    [scheduleRefresh],
  );

  const catchUp = useCallback(async () => {
    if (sequence.current < 0) return refresh();
    try {
      const { events } = await api.events(poolId, sequence.current);
      ingest(events);
    } catch {
      // Se reintenta en el siguiente ciclo.
    }
  }, [poolId, ingest, refresh]);

  useEffect(() => {
    void refresh();
    const pusher = realtimeClient();
    if (!pusher) return;
    const name = `bolsa.${poolId}`;
    const channel = pusher.subscribe(name);
    channel.bind_global((event: string, data: unknown) => {
      if (event.startsWith('pusher:') || typeof data !== 'object' || data === null) return;
      ingest([data as PoolEvent]);
    });
    const onState = ({ current }: { current: string }) => {
      const live = current === 'connected';
      setConnection(live ? 'live' : 'polling');
      if (live) void catchUp();
    };
    pusher.connection.bind('state_change', onState);
    if (pusher.connection.state === 'connected') setConnection('live');
    const giveUp = setTimeout(() => {
      if (pusher.connection.state !== 'connected') setConnection('polling');
    }, 3000);
    return () => {
      clearTimeout(giveUp);
      pusher.connection.unbind('state_change', onState);
      channel.unbind_global();
      pusher.unsubscribe(name);
    };
  }, [poolId, refresh, ingest, catchUp]);

  useEffect(() => {
    const id = setInterval(() => void catchUp(), connection === 'live' ? SAFETY_POLL_MS : POLL_MS);
    return () => {
      clearInterval(id);
    };
  }, [connection, catchUp]);

  useEffect(() => () => clearTimeout(refreshTimer.current), []);

  return { pool, error, connection, refresh };
}
