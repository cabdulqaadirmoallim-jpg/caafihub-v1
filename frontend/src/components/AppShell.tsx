import type { ReactNode } from 'react';
import CH from 'virtual:ch-core';
import { useI18n } from '../lib/i18n';
import { useSession } from '../lib/session';
import { LangSwitch } from './LangSwitch';

/* Logged-in header (like layouts/dash.blade.php): brand, business name and type, language, log out. */
export function AppShell({ children }: { children: ReactNode }) {
  const { t } = useI18n();
  const { me } = useSession();
  async function logout() { await CH.logout(); CH.env.redirect('/login'); }
  return (
    <div className="min-h-dvh">
      <header className="sticky top-0 z-30 border-b border-line bg-surface/95 backdrop-blur">
        <div className="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3">
          <a href={CH.homeFor(me)} className="font-bold text-brand">CaafiHub</a>
          {me.org && (
            <span className="min-w-0 truncate text-sm text-muted">
              {me.org.name} · {t('type.' + me.org.org_type)}
            </span>
          )}
          <span className="ml-auto" />
          <LangSwitch />
          <button type="button" onClick={logout} className="rounded-lg px-3 py-1.5 text-sm font-semibold text-muted hover:text-ink">
            {t('common.logout')}
          </button>
        </div>
      </header>
      <main className="mx-auto max-w-6xl px-4 py-5">{children}</main>
    </div>
  );
}

/* Business not verified yet (or suspended): same message as partials/pending.blade.php. */
export function Pending() {
  const { t } = useI18n();
  const { me, reload } = useSession();
  const org = me.org!;
  return (
    <section className="mx-auto max-w-lg space-y-4 rounded-2xl border border-line bg-surface p-6 text-center">
      <h2 className="text-xl font-bold">{t('pending.' + org.status)}</h2>
      <p className="text-muted">{t('pending.' + org.status + '_d')}</p>
      <dl className="grid grid-cols-3 gap-2 text-left text-sm">
        <div><dt className="text-muted">{t('f.org_name')}</dt><dd className="font-semibold">{org.name}</dd></div>
        <div><dt className="text-muted">{t('f.type')}</dt><dd className="font-semibold">{t('type.' + org.org_type)}</dd></div>
        <div><dt className="text-muted">{t('f.license')}</dt><dd className="font-semibold">{org.license_no || '—'}</dd></div>
      </dl>
      <button type="button" onClick={() => void reload()} className="rounded-lg bg-brand px-5 py-2.5 font-semibold text-white">{t('pending.refresh')}</button>
    </section>
  );
}
