/* Types for the shared business layer (public/assets/js/core.js), loaded via `virtual:ch-core`. */
declare module 'virtual:ch-core' {
  export type Lang = 'so' | 'en';
  export interface ApiErr extends Error { status: number }
  export interface Me {
    user: { id: number; email: string; name: string; role: 'owner' | 'staff' | 'admin' };
    org: null | {
      id: number; name: string; org_type: string; status: string; license_no?: string | null;
      business_kind?: string | null; city?: string | null; district?: string | null;
    };
    capabilities?: { can_sell: boolean; can_buy: boolean };
  }
  export interface Listing {
    id: number; unit_price_cents: number; min_order_qty: number; medicine_id: number;
    name: string; generic_name?: string | null; strength?: string | null; form?: string | null;
    requires_prescription: boolean | number; seller_org_id: number; seller_name: string; seller_type: string;
    seller_city?: string | null; seller_district?: string | null; available: number;
  }
  export interface CartLine {
    listing_id: number; name: string; strength?: string | null; form?: string | null; requires_prescription: boolean;
    unit_price_cents: number; min_order_qty: number; available: number; qty: number;
  }
  export interface CartIssue { listing_id: number; code: 'moq' | 'stock' | 'rx'; name: string; min?: number }
  export interface Cart {
    state(): { seller_org_id: number | null; seller_name: string | null; lines: CartLine[] };
    lines(): CartLine[];
    count(): number;
    total(): number;
    add(listing: Listing): { ok: true } | { ok: false; error: 'one_seller' | 'moq_gt_stock' };
    setQty(listingId: number, q: number | string): void;
    remove(listingId: number): void;
    clear(): void;
    issues(buyerType: string): CartIssue[];
    payload(paymentMethod: string, delivery: { address: string; phone: string }): {
      items: { listing_id: number; qty: number }[]; payment_method: string; delivery_address: string; delivery_phone: string;
    };
  }
  export interface CreditLine {
    id: number; seller_org_id: number; buyer_org_id: number; limit_cents: number; terms_days: number; active: number | boolean;
    other_name: string; owed_cents: number; overdue_cents: number; available_cents: number;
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
    deliveryOk(address: string, phone: string): boolean;
    createCart(storage: Storage, key?: string): Cart;
    passwordStrength(pw: string): { score: number; ok: boolean };
    money(cents: number, currency?: string): string;
  }
  const core: Core;
  export default core;
}
