import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import CH, { type Cart, type CreditLine, type Listing } from 'virtual:ch-core';
import { useI18n } from '../lib/i18n';
import { useSession } from '../lib/session';
import { useToast } from '../lib/toast';
import { money } from '../lib/money';
import { AppShell, Pending } from '../components/AppShell';
import { inputClass } from '../components/ui';

/*
 * React port of resources/views/partials/shop.blade.php + Alpine `shop`.
 * Search (+ area) -> cart (one seller per order) -> delivery + payment -> POST /orders.
 * The cart is the shared CH.createCart on sessionStorage key 'ch.cart', so it is the SAME cart as the Blade UI.
 * Every rule shown here is a UI hint only; the API re-checks all of them when the order is placed.
 */
export function ShopPage() {
  const { me } = useSession();
  const isAdmin = me.user.role === 'admin';
  const pending = !isAdmin && !!me.org && me.org.status !== 'verified';
  // Admins, accounts without a business, and accounts that cannot buy have no shop: send them where the Blade UI would.
  const canShop = !isAdmin && !!me.org && me.org.status === 'verified' && !!me.capabilities?.can_buy;
  useEffect(() => { if (!pending && !canShop) CH.env.redirect(CH.homeFor(me)); }, [pending, canShop, me]);
  return <AppShell>{pending ? <Pending /> : canShop ? <Shop /> : null}</AppShell>;
}

type Pay = 'cod' | 'mobile_money' | 'credit';

function useCart(): [Cart, { lines: ReturnType<Cart['lines']>; total: number; count: number; seller: string }, () => void] {
  const cart = useMemo(() => CH.createCart(CH.env.cartStorage), []);
  const snap = () => ({ lines: cart.lines().slice(), total: cart.total(), count: cart.count(), seller: cart.state().seller_name ?? '' });
  const [state, setState] = useState(snap);
  const sync = useCallback(() => setState(snap()), []); // cart is created once, so this never goes stale
  return [cart, state, sync];
}

function readJSON<T>(key: string, fallback: T): T {
  try { return (JSON.parse(CH.env.cartStorage.getItem(key) || 'null') as T) ?? fallback; } catch { return fallback; }
}

export function Shop() {
  const { t, err } = useI18n();
  const { me } = useSession();
  const toast = useToast();
  const buyerType = me.org?.org_type ?? '';

  const [q, setQ] = useState('');
  const [area, setArea] = useState(() => CH.env.cartStorage.getItem('ch.area') || '');
  const [results, setResults] = useState<Listing[]>([]);
  const [loading, setLoading] = useState(true);
  const [cart, c, sync] = useCart();
  const [open, setOpen] = useState(false);
  const [pay, setPay] = useState<Pay>('cod');
  const [placing, setPlacing] = useState(false);
  const saved = readJSON<{ address?: string; phone?: string }>('ch.delivery', {});
  const [address, setAddress] = useState(saved.address ?? '');
  const [phone, setPhone] = useState(saved.phone ?? '');
  const [credits, setCredits] = useState<CreditLine[]>([]);
  const fabRef = useRef<HTMLButtonElement>(null);
  const searchRef = useRef<HTMLInputElement>(null);
  const dialogRef = useRef<HTMLElement>(null);
  const [orderError, setOrderError] = useState('');

  // ---- search: debounced; a newer search always wins over a slower older one ----
  const seq = useRef(0);
  const search = useCallback(async (query: string, where: string) => {
    const mine = ++seq.current;
    setLoading(true);
    try { CH.env.cartStorage.setItem('ch.area', where.trim()); } catch { /* ignore */ }
    const qs = '?q=' + encodeURIComponent(query.trim()) + (where.trim() ? '&area=' + encodeURIComponent(where.trim()) : '');
    try {
      const rows = await CH.api<Listing[]>('GET', '/listings' + qs);
      if (mine === seq.current) setResults(rows);
    } catch (e) {
      if (mine === seq.current) toast(err(e instanceof Error ? e.message : e), 'err');
    } finally {
      if (mine === seq.current) setLoading(false);
    }
  }, [err, toast]);
  const first = useRef(true);
  useEffect(() => {
    if (first.current) { first.current = false; void search(q, area); return; }
    const h = setTimeout(() => void search(q, area), 350);
    return () => clearTimeout(h);
  }, [q, area, search]);

  // ---- credit (pay later) is for businesses only ----
  const loadCredit = useCallback(async () => {
    if (!buyerType || buyerType === 'customer') return;
    try { setCredits((await CH.api<{ received: CreditLine[] }>('GET', '/credit')).received); } catch { setCredits([]); }
  }, [buyerType]);
  useEffect(() => { void loadCredit(); }, [loadCredit]);

  const sellerId = c.lines.length ? cart.state().seller_org_id : null;
  const creditLine = credits.find((x) => x.seller_org_id === sellerId && !!x.active) ?? null;
  const creditOk = !!creditLine && creditLine.overdue_cents === 0 && c.total <= creditLine.available_cents;
  useEffect(() => { if (pay === 'credit' && !creditLine) setPay('cod'); }, [pay, creditLine]); // seller changed

  const problems = cart.issues(buyerType);
  const deliveryReady = CH.deliveryOk(address, phone);
  const rxLocked = (l: Listing) => buyerType === 'customer' && !!l.requires_prescription;
  const place = (l: Listing) => [l.seller_district, l.seller_city].filter(Boolean).join(', ');

  function add(l: Listing) {
    let r = cart.add(l);
    if (!r.ok && r.error === 'one_seller') {
      if (!window.confirm(t('cart.switch_seller', { seller: cart.state().seller_name ?? '' }))) return;
      cart.clear();
      r = cart.add(l);
    }
    if (!r.ok) { sync(); toast(t('cart.err_' + r.error), 'err'); return; } // sync: the cart may have been cleared
    sync();
    toast(t('cart.added', { name: l.name }));
  }
  function setQty(id: number, v: number | string) { cart.setQty(id, v); sync(); }
  function remove(id: number) {
    cart.remove(id); sync();
    if (!cart.count()) { setOpen(false); searchRef.current?.focus(); } // the cart button is gone; don't drop focus to <body>
  }
  function close() { setOpen(false); fabRef.current?.focus(); }

  const canPlace = !placing && cart.lines().length > 0 && problems.length === 0 && deliveryReady && (pay !== 'credit' || creditOk);

  async function checkout() {
    if (!canPlace) {
      if (!deliveryReady) toast(t('cart.need_delivery'), 'err');
      else if (pay === 'credit' && !creditOk) toast(t('cart.credit_short'), 'err');
      return;
    }
    setPlacing(true);
    setOrderError('');
    try {
      const delivery = { address, phone };
      const order = await CH.api<{ id: number }>('POST', '/orders', cart.payload(pay, delivery));
      try { CH.env.cartStorage.setItem('ch.delivery', JSON.stringify(delivery)); } catch { /* ignore */ }
      cart.clear(); sync(); setOpen(false); setPay('cod');
      toast(t('cart.placed', { id: order.id }));
      // Orders are still on the Blade dashboard during the migration: go there (orders tab).
      CH.env.redirect(CH.homeFor(me) + '#orders');
    } catch (e) {
      const msg = err(e instanceof Error ? e.message : e);
      setOrderError(msg); // shown inside the cart dialog, where focus is
      toast(msg, 'err');
      void search(q, area); // availability may have changed
    } finally {
      setPlacing(false);
    }
  }

  // Escape closes the cart.
  useEffect(() => {
    if (!open) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') { close(); return; }
      if (e.key !== 'Tab' || !dialogRef.current) return;
      // keep keyboard focus inside the modal cart
      const f = dialogRef.current.querySelectorAll<HTMLElement>('button:not([disabled]), input:not([disabled]), textarea, [href]');
      const first = f[0], last = f[f.length - 1];
      if (!first || !last) return;
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [open]);

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap gap-3">
        <input ref={searchRef} type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('shop.search_ph')}
          aria-label={t('shop.search_ph')} className={`${inputClass} min-w-0 flex-[1_1_16rem]`} />
        <input type="search" value={area} onChange={(e) => setArea(e.target.value)} maxLength={60} placeholder={t('shop.area_ph')}
          aria-label={t('shop.area_ph')} className={`${inputClass} min-w-0 flex-[0_1_15rem]`} />
      </div>

      {loading && <p className="text-center text-muted">{t('common.loading')}</p>}
      {!loading && results.length === 0 && <p className="rounded-2xl border border-line bg-surface p-8 text-center text-muted">{t('shop.empty')}</p>}

      <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-label={t('shop.search_ph')}>
        {results.map((l) => (
          <li key={l.id} className={`flex flex-col gap-2 rounded-2xl border border-line bg-surface p-4 ${rxLocked(l) ? 'opacity-75' : ''}`}>
            <div className="flex items-start justify-between gap-2">
              <h3 id={`listing-${l.id}`} className="font-bold">{l.name}{l.strength ? ' · ' + l.strength : ''}</h3>
              {!!l.requires_prescription && <span className="rounded bg-red-100 px-1.5 text-xs font-bold text-red-800 dark:bg-red-950 dark:text-red-200">Rx</span>}
            </div>
            <p className="text-sm text-muted">{[l.generic_name, l.form].filter(Boolean).join(' · ')}</p>
            <p className="text-sm">{l.seller_name} <span className="rounded bg-brand-soft px-1.5 text-xs">{t('type.' + l.seller_type)}</span></p>
            {place(l) && <p className="text-sm text-muted">📍 {place(l)}</p>}
            <div className="flex items-baseline justify-between">
              <strong className="text-lg">{money(l.unit_price_cents)}</strong>
              <span className="text-sm text-muted">{t('shop.stock', { n: l.available })}</span>
            </div>
            {l.min_order_qty > 1 && <p className="text-sm text-muted">{t('shop.moq', { n: l.min_order_qty })}</p>}
            {rxLocked(l) && <p className="text-sm font-medium text-amber-700 dark:text-amber-300">{t('shop.rx_locked')}</p>}
            <button type="button" disabled={rxLocked(l)} onClick={() => add(l)} aria-describedby={`listing-${l.id}`}
              className="mt-auto rounded-lg bg-brand px-4 py-2.5 font-semibold text-white hover:bg-brand-dark disabled:cursor-not-allowed disabled:opacity-50">
              {t('shop.add')}
            </button>
          </li>
        ))}
      </ul>

      {c.count > 0 && (
        <button ref={fabRef} type="button" onClick={() => setOpen(true)} aria-label={t('cart.title')}
          className="fixed bottom-5 right-5 z-40 flex items-center gap-3 rounded-full bg-brand px-5 py-3 font-semibold text-white shadow-xl">
          <span aria-hidden>🛒</span><span data-testid="cart-count">{c.count}</span><span>{money(c.total)}</span>
        </button>
      )}

      {open && (
        <div className="fixed inset-0 z-50 flex justify-end bg-black/40" onClick={(e) => { if (e.target === e.currentTarget) close(); }}>
          <aside ref={dialogRef} role="dialog" aria-modal="true" aria-labelledby="cart-title"
            className="flex h-full w-full max-w-md flex-col gap-4 overflow-y-auto bg-surface p-5 shadow-2xl">
            <div className="flex items-center justify-between">
              <h2 id="cart-title" className="text-xl font-bold">{t('cart.title')}</h2>
              <button type="button" onClick={close} aria-label={t('common.close')} autoFocus className="rounded-lg px-2 py-1 text-xl text-muted hover:text-ink">✕</button>
            </div>
            <p className="text-sm text-muted">{t('cart.from')} <strong className="text-ink">{c.seller}</strong></p>

            <ul className="divide-y divide-line">
              {c.lines.map((ln) => (
                <li key={ln.listing_id} className="flex flex-wrap items-center gap-2 py-3">
                  <div className="min-w-0 flex-1">
                    <strong className="block">{ln.name}{ln.strength ? ' · ' + ln.strength : ''}</strong>
                    <span className="text-sm text-muted">{money(ln.unit_price_cents)} × {ln.qty}</span>
                  </div>
                  <div className="flex items-center rounded-lg border border-line">
                    <button type="button" aria-label="-" disabled={ln.qty <= 1} onClick={() => setQty(ln.listing_id, ln.qty - 1)} className="px-3 py-1.5 disabled:opacity-40">−</button>
                    <QtyInput qty={ln.qty} max={ln.available} label={ln.name} onCommit={(v) => setQty(ln.listing_id, v)} />
                    <button type="button" aria-label="+" disabled={ln.qty >= ln.available} onClick={() => setQty(ln.listing_id, ln.qty + 1)} className="px-3 py-1.5 disabled:opacity-40">+</button>
                  </div>
                  <strong className="w-20 text-right">{money(ln.qty * ln.unit_price_cents)}</strong>
                  <button type="button" onClick={() => remove(ln.listing_id)} aria-label={t('common.remove')} className="px-2 text-muted hover:text-ink">✕</button>
                </li>
              ))}
            </ul>

            {problems.map((p) => (
              <p key={p.listing_id + p.code} role="alert" className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-200">
                {t('cart.issue_' + p.code, { name: p.name, min: p.min ?? '' })}
              </p>
            ))}

            <fieldset className="space-y-3 rounded-xl border border-line p-3">
              <legend className="px-1 text-sm font-semibold">{t('cart.delivery')}</legend>
              <label className="block space-y-1">
                <span className="text-sm">{t('cart.address')}</span>
                <textarea rows={2} maxLength={300} value={address} onChange={(e) => setAddress(e.target.value)}
                  placeholder={t('cart.address_ph')} autoComplete="street-address" className={inputClass} />
              </label>
              <label className="block space-y-1">
                <span className="text-sm">{t('cart.phone')}</span>
                <input type="tel" inputMode="tel" maxLength={24} value={phone} onChange={(e) => setPhone(e.target.value)}
                  placeholder="+252 61 234 5678" autoComplete="tel" className={inputClass} />
              </label>
              {!deliveryReady && <small className="block text-muted">{t('cart.need_delivery')}</small>}
            </fieldset>

            <fieldset className="space-y-2 rounded-xl border border-line p-3">
              <legend className="px-1 text-sm font-semibold">{t('cart.pay')}</legend>
              {(['cod', 'mobile_money'] as const).map((m) => (
                <label key={m} className="flex items-center gap-2">
                  <input type="radio" name="pay" value={m} checked={pay === m} onChange={() => setPay(m)} />{t('pay.' + m)}
                </label>
              ))}
              {creditLine && (
                <label className="flex items-start gap-2">
                  <input type="radio" name="pay" value="credit" className="mt-1" checked={pay === 'credit'} disabled={!creditOk} onChange={() => setPay('credit')} />
                  <span>
                    {t('pay.credit')}
                    <small className="block text-muted">{t('cart.credit_info', { amount: money(creditLine.available_cents), n: creditLine.terms_days })}</small>
                    {!creditOk && <small className="block text-amber-700 dark:text-amber-300">{creditLine.overdue_cents > 0 ? t('cart.credit_overdue') : t('cart.credit_short')}</small>}
                  </span>
                </label>
              )}
              <small className="block text-muted">{t('cart.pay_note')}</small>
            </fieldset>

            {orderError && <p role="alert" className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-200">{orderError}</p>}

            <div className="flex items-baseline justify-between border-t border-line pt-3">
              <span>{t('cart.total')}</span>
              <strong className="text-2xl">{money(c.total)}</strong>
            </div>
            <button type="button" onClick={checkout} disabled={!canPlace}
              className="rounded-lg bg-brand px-4 py-3 font-semibold text-white hover:bg-brand-dark disabled:cursor-not-allowed disabled:opacity-50">
              {placing ? t('common.loading') : t('cart.place')}
            </button>
          </aside>
        </div>
      )}
    </div>
  );
}

/* Quantity box: what you see is always what will be ordered. Commits on blur or Enter; the shared cart clamps
   (1..stock) and the box then shows the clamped value, even if it equals the previous quantity. */
function QtyInput({ qty, max, label, onCommit }: { qty: number; max: number; label: string; onCommit: (v: string) => void }) {
  const [draft, setDraft] = useState(String(qty));
  useEffect(() => { setDraft(String(qty)); }, [qty]);
  const commit = () => { onCommit(draft); setDraft(String(qty)); };
  return (
    <input type="number" min={1} max={max} aria-label={label} value={draft}
      onChange={(e) => setDraft(e.target.value)} onBlur={commit}
      onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); commit(); } }}
      className="w-14 border-x border-line bg-transparent py-1.5 text-center" />
  );
}

