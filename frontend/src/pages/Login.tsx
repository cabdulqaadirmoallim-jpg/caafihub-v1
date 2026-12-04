import { useEffect, useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import CH from 'virtual:ch-core';
import { useI18n } from '../lib/i18n';
import { LangSwitch } from '../components/LangSwitch';

/*
 * React port of resources/views/auth/login.blade.php + Alpine `loginForm`.
 * Uses the shared CH.login (Supabase-backed /auth/login + /me), same token storage, same redirect target,
 * so a user logged in here lands on the existing Blade dashboard during the migration.
 */
export function Login() {
  const { t, err } = useI18n();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [show, setShow] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  // Already logged in: go straight to the right dashboard (an expired session is cleared instead).
  useEffect(() => {
    if (!CH.Auth.token()) return;
    let cancelled = false;
    CH.api('GET', '/me')
      .then((me) => { if (!cancelled) CH.env.redirect(CH.homeFor(me as never)); })
      .catch(() => { CH.Auth.clear(); });
    return () => { cancelled = true; };
  }, []);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setError('');
    if (!CH.isEmail(email) || !password) { setError(t('login.fill')); return; }
    setLoading(true);
    try {
      const me = await CH.login(email.trim(), password);
      CH.env.redirect(CH.homeFor(me));
    } catch (ex) {
      setError(err(ex instanceof Error ? ex.message : ex));
    } finally {
      setLoading(false);
    }
  }

  return (
    <main className="grid min-h-dvh md:grid-cols-2">
      <aside className="hidden flex-col justify-center gap-4 bg-brand p-12 text-white md:flex">
        <a href="/" className="text-xl font-bold">CaafiHub</a>
        <h2 className="text-3xl font-bold leading-tight">{t('land.title')}</h2>
        <p className="text-white/85">{t('land.lead')}</p>
      </aside>

      <section className="flex items-center justify-center p-5">
        <div className="w-full max-w-sm space-y-5 rounded-2xl border border-line bg-surface p-6 shadow-sm">
          <div className="flex items-center justify-between gap-3">
            <h1 className="text-2xl font-bold">{t('login.title')}</h1>
            <LangSwitch />
          </div>
          <p className="text-muted">{t('login.sub')}</p>

          <form className="space-y-4" onSubmit={submit} noValidate>
            <label className="block space-y-1">
              <span className="text-sm font-semibold">{t('f.email')}</span>
              <input
                type="email" autoComplete="username" required value={email}
                onChange={(e) => setEmail(e.target.value)}
                className="w-full rounded-lg border border-line bg-surface px-3 py-2.5 outline-none focus:border-brand focus:ring-2 focus:ring-brand/30"
              />
            </label>
            <label className="block space-y-1">
              <span className="text-sm font-semibold">{t('f.password')}</span>
              <span className="flex gap-2">
                <input
                  type={show ? 'text' : 'password'} autoComplete="current-password" required value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  className="w-full rounded-lg border border-line bg-surface px-3 py-2.5 outline-none focus:border-brand focus:ring-2 focus:ring-brand/30"
                />
                <button
                  type="button" onClick={() => setShow((s) => !s)} aria-label={t('f.show_pw')} aria-pressed={show}
                  className="rounded-lg border border-line px-3 text-sm text-muted hover:text-ink"
                >
                  {show ? '🙈' : '👁'}
                </button>
              </span>
            </label>

            {error && <p role="alert" className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-200">{error}</p>}

            <button
              type="submit" disabled={loading}
              className="w-full rounded-lg bg-brand px-4 py-3 font-semibold text-white hover:bg-brand-dark disabled:opacity-60"
            >
              {loading ? t('common.loading') : t('login.submit')}
            </button>
          </form>

          <p className="text-center text-sm text-muted">
            {t('login.no_account')} <Link to="/register" className="font-semibold text-brand hover:underline">{t('login.create')}</Link>
          </p>
        </div>
      </section>
    </main>
  );
}
