import { useEffect, useMemo, useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import CH from 'virtual:ch-core';
import { useI18n } from '../lib/i18n';
import { LangSwitch } from '../components/LangSwitch';
import { ErrorAlert, Field, TextInput, inputClass } from '../components/ui';

/*
 * React port of resources/views/auth/register.blade.php + Alpine `registerWizard`.
 * Customer: 1 type -> 2 account. Business: 1 type -> 2 business -> 3 account.
 * Same API calls (GET /meta/org-types, POST /auth/register, then the shared CH.login) and the same request bodies.
 * The server stays the authority: it re-validates everything and decides which types may register.
 */
const ORG_TYPES = ['customer', 'retailer', 'wholesaler', 'distributor', 'manufacturer'] as const;

interface Option { id: string; orgType: string; kind: '' | 'pharmacy' | 'clinic' }

// Landing-page deep links (/register?type=...). Includes manufacturer (the Blade map lacks it).
const DEEP_LINKS: Record<string, [string, Option['kind']]> = {
  customer: ['customer', ''], pharmacy: ['retailer', 'pharmacy'], clinic: ['retailer', 'clinic'],
  wholesaler: ['wholesaler', ''], distributor: ['distributor', ''], manufacturer: ['manufacturer', ''],
};

interface Form {
  org_type: string; business_kind: Option['kind']; org_name: string; license_no: string;
  city: string; district: string; name: string; email: string; password: string; password2: string;
}
const EMPTY: Form = { org_type: '', business_kind: '', org_name: '', license_no: '', city: '', district: '', name: '', email: '', password: '', password2: '' };

export function Register() {
  const { t, err } = useI18n();
  const [params] = useSearchParams();
  const [types, setTypes] = useState<string[] | null>(null);
  const [step, setStep] = useState(1);
  const [form, setForm] = useState<Form>(EMPTY);
  const [show, setShow] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const isBusiness = !!form.org_type && form.org_type !== 'customer';
  const lastStep = isBusiness ? 3 : 2; // the last step is always the account step
  const strength = CH.passwordStrength(form.password);
  const set = (k: keyof Form) => (e: { target: { value: string } }) => setForm((f) => ({ ...f, [k]: e.target.value }));

  // Only the types the server currently allows to register (trade map); safe fallback if the call fails.
  useEffect(() => {
    let cancelled = false;
    CH.api<{ org_types: string[] }>('GET', '/meta/org-types')
      .then((r) => { if (!cancelled) setTypes(r.org_types); })
      .catch(() => { if (!cancelled) setTypes(['customer', 'retailer', 'wholesaler']); });
    return () => { cancelled = true; };
  }, []);

  const options = useMemo<Option[]>(() => {
    const out: Option[] = [];
    for (const ty of ORG_TYPES) {
      if (!types?.includes(ty)) continue;
      if (ty === 'retailer') {
        out.push({ id: 'pharmacy', orgType: 'retailer', kind: 'pharmacy' }, { id: 'clinic', orgType: 'retailer', kind: 'clinic' });
      } else {
        out.push({ id: ty, orgType: ty, kind: '' });
      }
    }
    return out;
  }, [types]);

  function pick(orgType: string, kind: Option['kind']) {
    setForm((f) => ({ ...f, org_type: orgType, business_kind: kind }));
    setError('');
    setStep(2);
  }

  // Preselect from ?type= once the allowed types are known.
  useEffect(() => {
    const pre = params.get('type');
    const target = pre ? DEEP_LINKS[pre] : undefined;
    if (types && target && types.includes(target[0]) && !form.org_type) pick(target[0], target[1]);
  }, [types]);

  function validate(s: number): string {
    const f = form;
    if (s === 1 && !f.org_type) return t('reg.err_type');
    if (isBusiness && s === 2) {
      if (!f.org_name.trim()) return t('reg.err_org');
      if (!f.license_no.trim()) return t('reg.err_license');
      if (!CH.placeOk(f.city) || !CH.placeOk(f.district)) return t('reg.err_location');
    }
    if (s === lastStep) {
      if (!f.name.trim()) return t('reg.err_name');
      if (!CH.isEmail(f.email)) return t('reg.err_email');
      if (!strength.ok) return t('reg.err_pw');
      if (f.password !== f.password2) return t('reg.err_pw2');
    }
    return '';
  }

  function next() {
    const e = validate(step);
    setError(e);
    if (!e && step < lastStep) setStep(step + 1);
  }
  function back() { setError(''); if (step > 1) setStep(step - 1); }

  async function submit() {
    const e = validate(step);
    setError(e);
    if (e) return;
    const f = form;
    const body: Record<string, string> = isBusiness
      ? { org_type: f.org_type, org_name: f.org_name.trim(), license_no: f.license_no.trim(), city: f.city.trim(), district: f.district.trim(), name: f.name.trim(), email: f.email.trim(), password: f.password }
      : { org_type: 'customer', org_name: f.name.trim(), name: f.name.trim(), email: f.email.trim(), password: f.password }; // a customer is a one-person organization
    if (f.org_type === 'retailer') body.business_kind = f.business_kind || 'pharmacy';
    setLoading(true);
    try {
      await CH.api('POST', '/auth/register', body);
      const me = await CH.login(f.email.trim(), f.password);
      CH.env.redirect(CH.homeFor(me));
    } catch (ex) {
      setError(err(ex instanceof Error ? ex.message : ex));
    } finally {
      setLoading(false);
    }
  }

  return (
    <main className="grid min-h-dvh md:grid-cols-[2fr_3fr]">
      <aside className="hidden flex-col justify-center gap-5 bg-brand p-12 text-white md:flex">
        <a href="/" className="text-xl font-bold">CaafiHub</a>
        <h2 className="text-3xl font-bold leading-tight">{t('reg.side_title')}</h2>
        <ul className="space-y-3 text-white/90">
          {['reg.side_1', 'reg.side_2', 'reg.side_3'].map((k) => <li key={k} className="flex gap-2"><span aria-hidden>✓</span>{t(k)}</li>)}
        </ul>
      </aside>

      <section className="flex items-center justify-center p-5">
        <div className="w-full max-w-xl space-y-5 rounded-2xl border border-line bg-surface p-6 shadow-sm">
          <div className="flex items-center justify-between gap-3">
            <h1 className="text-2xl font-bold">{t('reg.title')}</h1>
            <LangSwitch />
          </div>

          {form.org_type && (
            <ol className="flex gap-2" aria-label="steps">
              {Array.from({ length: lastStep }, (_, i) => i + 1).map((n) => (
                <li key={n} aria-current={n === step ? 'step' : undefined}
                  className={`grid size-8 place-items-center rounded-full text-sm font-bold ${n < step ? 'bg-brand text-white' : n === step ? 'border-2 border-brand text-brand' : 'border border-line text-muted'}`}>
                  {n < step ? '✓' : n}
                </li>
              ))}
            </ol>
          )}

          {step === 1 && (
            <section className="space-y-3">
              <p className="text-muted">{t('reg.pick')}</p>
              {types === null ? <p className="text-muted">{t('common.loading')}</p> : (
                <div className="grid gap-3 sm:grid-cols-2">
                  {options.map((o) => {
                    const picked = form.org_type === o.orgType && form.business_kind === o.kind;
                    return (
                      <button key={o.id} type="button" onClick={() => pick(o.orgType, o.kind)} aria-pressed={picked}
                        className={`rounded-xl border p-4 text-left hover:border-brand ${picked ? 'border-brand bg-brand-soft' : 'border-line'}`}>
                        <strong className="block">{t('land.' + o.id)}</strong>
                        <span className="text-sm text-muted">{t('reg.d_' + o.id)}</span>
                      </button>
                    );
                  })}
                </div>
              )}
            </section>
          )}

          {step === 2 && isBusiness && (
            <section className="space-y-4">
              <p className="rounded-lg bg-brand-soft px-3 py-2 text-sm">{t('reg.verify_note')}</p>
              <Field label={t('f.org_name')}><TextInput value={form.org_name} onChange={set('org_name')} autoComplete="organization" /></Field>
              <Field label={t('f.license')} help={t('f.license_help')}><TextInput value={form.license_no} onChange={set('license_no')} /></Field>
              <div className="grid gap-4 sm:grid-cols-2">
                <Field label={t('f.city')}><TextInput value={form.city} onChange={set('city')} maxLength={60} autoComplete="address-level2" placeholder={t('f.city_ph')} /></Field>
                <Field label={t('f.district')}><TextInput value={form.district} onChange={set('district')} maxLength={60} autoComplete="address-level3" placeholder={t('f.district_ph')} /></Field>
              </div>
              <small className="block text-xs text-muted">{t('f.location_help')}</small>
            </section>
          )}

          {step === lastStep && form.org_type && (
            <section className="space-y-4">
              <Field label={isBusiness ? t('f.contact_name') : t('f.full_name')}><TextInput value={form.name} onChange={set('name')} autoComplete="name" /></Field>
              <Field label={t('f.email')}><TextInput type="email" value={form.email} onChange={set('email')} autoComplete="email" /></Field>
              <Field label={t('f.password')} help={t('f.pw_help')}>
                <span className="flex gap-2">
                  <input type={show ? 'text' : 'password'} value={form.password} onChange={set('password')} autoComplete="new-password" className={inputClass} />
                  <button type="button" onClick={() => setShow((s) => !s)} aria-label={t('f.show_pw')} aria-pressed={show}
                    className="rounded-lg border border-line px-3 text-sm text-muted hover:text-ink">{show ? '🙈' : '👁'}</button>
                </span>
                <span className="mt-1 grid grid-cols-4 gap-1" data-testid="pw-meter" data-score={strength.score} aria-hidden>
                  {[1, 2, 3, 4].map((i) => <i key={i} className={`h-1.5 rounded ${i <= strength.score ? 'bg-brand' : 'bg-line'}`} />)}
                </span>
              </Field>
              <Field label={t('f.password2')}>
                <input type={show ? 'text' : 'password'} value={form.password2} onChange={set('password2')} autoComplete="new-password" className={inputClass} />
              </Field>
            </section>
          )}

          <ErrorAlert message={error} />

          {form.org_type && (
            <div className="flex items-center justify-between gap-3">
              {step > 1 ? <button type="button" onClick={back} className="rounded-lg px-4 py-2.5 font-semibold text-muted hover:text-ink">{t('common.back')}</button> : <span />}
              {step < lastStep && step > 1 && (
                <button type="button" onClick={next} className="rounded-lg bg-brand px-5 py-2.5 font-semibold text-white hover:bg-brand-dark">{t('common.next')}</button>
              )}
              {step === lastStep && step > 1 && (
                <button type="button" onClick={submit} disabled={loading} className="rounded-lg bg-brand px-5 py-2.5 font-semibold text-white hover:bg-brand-dark disabled:opacity-60">
                  {loading ? t('common.loading') : t('reg.submit')}
                </button>
              )}
            </div>
          )}

          <p className="text-center text-sm text-muted">
            {t('reg.have')} <Link to="/login" className="font-semibold text-brand hover:underline">{t('login.title')}</Link>
          </p>
        </div>
      </section>
    </main>
  );
}
