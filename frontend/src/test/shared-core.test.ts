import { describe, expect, it } from 'vitest';
import CH from 'virtual:ch-core';

/* Guards the bridge to public/assets/js/core.js: React must see the same rules and texts as the Blade UI. */
describe('shared core bridge', () => {
  it('exposes the live core API', () => {
    for (const fn of ['api', 'login', 'logout', 'homeFor', 't', 'errorText', 'isEmail', 'money'] as const) {
      expect(typeof CH[fn]).toBe('function');
    }
    expect(CH.LANGS).toEqual(['so', 'en']);
  });

  it('routes every account type to the same dashboard as the Blade UI', () => {
    const me = (org_type: string, extra: Record<string, unknown> = {}) => ({
      user: { id: 1, email: 'x@x.so', name: 'X', role: 'owner' as const },
      org: { id: 1, name: 'O', org_type, status: 'verified', ...extra },
    });
    expect(CH.homeFor(me('customer'))).toBe('/customer');
    expect(CH.homeFor(me('retailer', { business_kind: 'pharmacy' }))).toBe('/retailer');
    expect(CH.homeFor(me('retailer', { business_kind: 'clinic' }))).toBe('/clinic');
    for (const ty of ['wholesaler', 'distributor', 'manufacturer']) expect(CH.homeFor(me(ty))).toBe('/wholesaler');
    expect(CH.homeFor({ user: { id: 1, email: 'a@x.so', name: 'A', role: 'admin' }, org: null })).toBe('/admin');
    expect(CH.homeFor(null)).toBe('/login');
  });

  it('uses the shared dictionary in both languages', () => {
    expect(CH.t('login.title', null, 'en')).toBe('Log in');
    expect(CH.t('login.title', null, 'so')).toBe('Gal');
  });
});
