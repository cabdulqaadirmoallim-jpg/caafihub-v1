/* Types for the shared business layer (public/assets/js/core.js), loaded via `virtual:ch-core`. */
declare module 'virtual:ch-core' {
  export type Lang = 'so' | 'en';
  export interface ApiErr extends Error { status: number }
  export interface Me {
    user: { id: number; email: string; name: string; role: 'owner' | 'staff' | 'admin' };
    org: null | {
      id: number; name: string; org_type: string; status: string;
      business_kind?: string | null; city?: string | null; district?: string | null;
    };
    capabilities?: { can_sell: boolean; can_buy: boolean };
  }
  interface Storage { getItem(k: string): string | null; setItem(k: string, v: string): void; removeItem(k: string): void }
  interface Core {
    env: {
      storage: Storage; cartStorage: Storage;
      fetch: typeof fetch; redirect: (url: string) => void; today: () => string;
    };
    LANGS: Lang[];
    lang(): Lang;
    setLang(l: Lang): void;
    t(key: string, params?: Record<string, string | number> | null, lang?: Lang): string;
    errorText(message: unknown, lang?: Lang): string;
    api<T = unknown>(method: string, path: string, body?: unknown): Promise<T>;
    Auth: { token(): string | null; refreshToken(): string | null; clear(): void };
    login(email: string, password: string): Promise<Me>;
    logout(): Promise<void>;
    homeFor(me: Me | null): string;
    isEmail(s: string): boolean;
    placeOk(s: string): boolean;
    passwordStrength(pw: string): { score: number; ok: boolean };
    money(cents: number, currency?: string): string;
  }
  const core: Core;
  export default core;
}
