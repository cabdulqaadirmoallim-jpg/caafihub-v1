import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';
import CH, { type Me } from 'virtual:ch-core';

/*
 * Logged-in session for React screens. Mirrors the Blade `dash` shell: no token -> /login; the user is loaded
 * from GET /me. A 401 is handled inside the shared CH.api (refresh once, else clear + redirect to /login).
 */
interface Session { me: Me; reload: () => Promise<void> }
const Ctx = createContext<Session | null>(null);

export function RequireSession({ children, loading, failed }: {
  children: ReactNode; loading: ReactNode; failed: (message: string) => ReactNode;
}) {
  const [me, setMe] = useState<Me | null>(null);
  const [error, setError] = useState('');

  const reload = useCallback(async () => {
    try { setMe(await CH.api<Me>('GET', '/me')); setError(''); } catch (e) {
      const status = (e as { status?: number }).status;
      if (status !== 401) setError(e instanceof Error ? e.message : String(e)); // 401: CH.api already redirected
    }
  }, []);

  useEffect(() => {
    if (!CH.Auth.token()) { CH.env.redirect('/login'); return; }
    void reload();
  }, [reload]);

  if (error) return <>{failed(error)}</>;
  if (!me) return <>{loading}</>;
  return <Ctx.Provider value={{ me, reload }}>{children}</Ctx.Provider>;
}

export function useSession(): Session {
  const v = useContext(Ctx);
  if (!v) throw new Error('useSession must be used inside <RequireSession>');
  return v;
}
