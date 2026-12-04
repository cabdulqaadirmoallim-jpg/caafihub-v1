import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import CH from 'virtual:ch-core';
import { App } from '../App';
import { I18nProvider } from '../lib/i18n';

const json = (status: number, body: unknown) => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });

const L = (o: Record<string, unknown> = {}) => ({
  id: 11, unit_price_cents: 250, min_order_qty: 1, medicine_id: 1, name: 'Paracetamol', generic_name: 'Acetaminophen',
  strength: '500mg', form: 'tablet', requires_prescription: false, seller_org_id: 7, seller_name: 'Hodan Pharmacy',
  seller_type: 'retailer', seller_city: 'Mogadishu', seller_district: 'Hodan', available: 40, ...o,
});
const ME = {
  customer: { user: { id: 1, email: 'c@x.so', name: 'C', role: 'owner' }, org: { id: 3, name: 'Cali', org_type: 'customer', status: 'verified' }, capabilities: { can_sell: false, can_buy: true } },
  pharmacy: { user: { id: 2, email: 'p@x.so', name: 'P', role: 'owner' }, org: { id: 4, name: 'Shifo', org_type: 'retailer', status: 'verified', business_kind: 'pharmacy' }, capabilities: { can_sell: true, can_buy: true } },
  pending: { user: { id: 2, email: 'p@x.so', name: 'P', role: 'owner' }, org: { id: 4, name: 'Shifo', org_type: 'retailer', status: 'pending', license_no: 'LIC-1' }, capabilities: { can_sell: true, can_buy: true } },
  manufacturer: { user: { id: 5, email: 'm@x.so', name: 'M', role: 'owner' }, org: { id: 9, name: 'Mfr', org_type: 'manufacturer', status: 'verified' }, capabilities: { can_sell: true, can_buy: false } },
  admin: { user: { id: 6, email: 'a@x.so', name: 'A', role: 'admin' }, org: null },
};

let redirect: ReturnType<typeof vi.fn>;
let calls: { url: string; init: RequestInit }[];
let routes: Record<string, (url: string, init: RequestInit) => Response | Promise<Response>>;

function setup(me: unknown, extra: typeof routes = {}) {
  calls = [];
  routes = {
    '/me': () => json(200, me),
    '/listings': () => json(200, [L(), L({ id: 12, name: 'Amoxicillin', requires_prescription: true, unit_price_cents: 500 })]),
    '/credit': () => json(200, { given: [], received: [], candidates: [] }),
    ...extra,
  };
  CH.env.fetch = vi.fn(async (url: string, init: RequestInit) => {
    calls.push({ url, init });
    const key = Object.keys(routes).sort((a, b) => b.length - a.length).find((k) => url === k || url.startsWith(k + '?') || url.startsWith(k + '/'));
    if (!key) throw new Error('unexpected ' + url);
    return routes[key]!(url, init);
  }) as never;
}

function renderShop() {
  localStorage.setItem('ch.lang', 'en');
  localStorage.setItem('ch.token', 'T');
  return render(<MemoryRouter initialEntries={['/shop']}><I18nProvider><App /></I18nProvider></MemoryRouter>);
}
const user = () => userEvent.setup();

beforeEach(() => {
  CH.env.storage = localStorage;
  CH.env.cartStorage = sessionStorage;
  redirect = vi.fn();
  CH.env.redirect = redirect as never;
});
afterEach(() => { vi.restoreAllMocks(); vi.useRealTimers(); });

describe('Shop (React): access', () => {
  it('without a session goes to /login', () => {
    setup(ME.customer);
    localStorage.setItem('ch.lang', 'en');
    render(<MemoryRouter initialEntries={['/shop']}><I18nProvider><App /></I18nProvider></MemoryRouter>);
    expect(redirect).toHaveBeenCalledWith('/login');
  });

  it('an unverified business sees the pending notice, not the shop', async () => {
    setup(ME.pending);
    renderShop();
    expect(await screen.findByRole('heading', { name: 'Waiting for verification' })).toBeInTheDocument();
    expect(screen.getByText('LIC-1')).toBeInTheDocument();
    expect(calls.some((c) => c.url.startsWith('/listings'))).toBe(false);
  });

  it.each([['manufacturer', '/wholesaler'], ['admin', '/admin']] as const)('%s (cannot buy) is sent to their dashboard', async (who, home) => {
    setup(ME[who]);
    renderShop();
    await waitFor(() => expect(redirect).toHaveBeenCalledWith(home));
    expect(calls.some((c) => c.url.startsWith('/listings'))).toBe(false);
  });
});

describe('Shop (React): search and cart', () => {
  it('loads listings with seller, place, price and stock; customers cannot add Rx items; no credit call for customers', async () => {
    setup(ME.customer);
    renderShop();
    const card = (await screen.findByText(/Paracetamol/)).closest('li')!;
    expect(within(card).getByText('Hodan Pharmacy')).toBeInTheDocument();
    expect(within(card).getByText(/Hodan, Mogadishu/)).toBeInTheDocument();
    expect(within(card).getByText('$2.50')).toBeInTheDocument();
    expect(within(card).getByText('In stock: 40')).toBeInTheDocument();
    const rx = screen.getByText(/Amoxicillin/).closest('li')!;
    expect(within(rx).getByRole('button', { name: 'Add to cart' })).toBeDisabled();
    expect(within(rx).getByText('Needs a prescription. Buy it at a pharmacy.')).toBeInTheDocument();
    expect(calls.some((c) => c.url === '/credit')).toBe(false);
    expect(calls[1]!.url).toBe('/listings?q=');
  });

  it('search and area are debounced, sent to the API, the area is remembered, and a stale reply is ignored', async () => {
    let slow: (r: Response) => void = () => {};
    setup(ME.customer, {
      '/listings': (url) => {
        if (url.includes('q=par&')) return new Promise<Response>((res) => { slow = res; });
        return json(200, url.includes('q=para') ? [L({ name: 'Para-new' })] : [L()]);
      },
    });
    renderShop();
    await screen.findByText(/Paracetamol/);
    await user().type(screen.getByRole('searchbox', { name: 'Area: district or city' }), 'Hodan');
    await user().type(screen.getByRole('searchbox', { name: 'Search medicines…' }), 'par');
    await waitFor(() => expect(calls.some((c) => c.url === '/listings?q=par&area=Hodan')).toBe(true));
    await user().type(screen.getByRole('searchbox', { name: 'Search medicines…' }), 'a');
    expect(await screen.findByText(/Para-new/)).toBeInTheDocument();
    await act(async () => { slow(json(200, [L({ name: 'STALE' })])); });
    expect(screen.queryByText(/STALE/)).toBeNull();
    expect(sessionStorage.getItem('ch.area')).toBe('Hodan');
  });

  it('cart: add, quantity limits, one seller per order (confirm), and it is the same cart as the Blade UI', async () => {
    sessionStorage.setItem('ch.cart', JSON.stringify({ seller_org_id: 7, seller_name: 'Hodan Pharmacy', lines: [
      { listing_id: 11, name: 'Paracetamol', strength: '500mg', requires_prescription: false, unit_price_cents: 250, min_order_qty: 1, available: 40, qty: 3 },
    ] }));
    setup(ME.customer, { '/listings': () => json(200, [L(), L({ id: 99, name: 'Ibuprofen', seller_org_id: 8, seller_name: 'Other Shop' })]) });
    renderShop();
    expect(await screen.findByTestId('cart-count')).toHaveTextContent('3'); // cart started in Blade
    await user().click(within((await screen.findByText(/Paracetamol/)).closest('li')!).getByRole('button', { name: 'Add to cart' }));
    expect(screen.getByTestId('cart-count')).toHaveTextContent('4');
    const confirm = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true);
    const other = within(screen.getByText(/Ibuprofen/).closest('li')!).getByRole('button', { name: 'Add to cart' });
    await user().click(other);
    expect(screen.getByTestId('cart-count')).toHaveTextContent('4'); // declined: unchanged
    await user().click(other);
    expect(confirm).toHaveBeenCalledTimes(2);
    expect(screen.getByTestId('cart-count')).toHaveTextContent('1'); // switched seller
    expect(JSON.parse(sessionStorage.getItem('ch.cart')!).seller_name).toBe('Other Shop');
  });
});

describe('Shop (React): checkout', () => {
  async function openCartWithParacetamol(me: unknown, extra: typeof routes = {}) {
    setup(me, extra);
    renderShop();
    await user().click(within((await screen.findByText(/Paracetamol/)).closest('li')!).getByRole('button', { name: 'Add to cart' }));
    await user().click(screen.getByRole('button', { name: 'Cart' }));
    return screen.getByRole('dialog');
  }

  it('needs delivery details, then posts the exact order body, remembers delivery, clears the cart, goes to orders', async () => {
    let body: unknown = null;
    const dlg = await openCartWithParacetamol(ME.customer, { '/orders': (_u, init) => { body = JSON.parse(String(init.body)); return json(201, { id: 77 }); } });
    const place = within(dlg).getByRole('button', { name: 'Place order' });
    expect(place).toBeDisabled();
    expect(within(dlg).getByText('Add a delivery address and a phone number.')).toBeInTheDocument();
    await user().click(within(dlg).getByRole('button', { name: '+' }));
    await user().type(within(dlg).getByLabelText('Delivery address'), ' Hodan, near KM4 ');
    await user().type(within(dlg).getByLabelText('Phone number'), '+252 61 234 5678');
    await user().click(within(dlg).getByLabelText('Mobile money'));
    expect(within(dlg).getAllByText('$5.00')).toHaveLength(2); // line total and order total: 2 × $2.50
    await user().click(place);
    await waitFor(() => expect(redirect).toHaveBeenCalledWith('/customer#orders'));
    expect(body).toEqual({ items: [{ listing_id: 11, qty: 2 }], payment_method: 'mobile_money', delivery_address: 'Hodan, near KM4', delivery_phone: '+252 61 234 5678' });
    expect(JSON.parse(sessionStorage.getItem('ch.delivery')!)).toEqual({ address: ' Hodan, near KM4 ', phone: '+252 61 234 5678' });
    expect(JSON.parse(sessionStorage.getItem('ch.cart')!).lines).toEqual([]);
  });

  it('a server refusal shows the translated error and keeps the cart', async () => {
    sessionStorage.setItem('ch.delivery', JSON.stringify({ address: 'Hodan district', phone: '0612345678' }));
    const dlg = await openCartWithParacetamol(ME.customer, { '/orders': () => json(400, { error: 'Paracetamol: not enough stock' }) });
    await user().click(within(dlg).getByRole('button', { name: 'Place order' }));
    expect(await screen.findAllByText(CH.errorText('Paracetamol: not enough stock', 'en'))).toHaveLength(2); // toast + inside the cart
    expect(redirect).not.toHaveBeenCalled();
    expect(JSON.parse(sessionStorage.getItem('ch.cart')!).lines).toHaveLength(1);
  });

  it('businesses see pay-later only for a seller that gave them credit, and only within the limit', async () => {
    sessionStorage.setItem('ch.delivery', JSON.stringify({ address: 'Hodan district', phone: '0612345678' }));
    const credit = (o: Record<string, unknown>) => ({ '/credit': () => json(200, { given: [], candidates: [], received: [
      { id: 1, seller_org_id: 7, buyer_org_id: 4, limit_cents: 10000, terms_days: 30, active: 1, other_name: 'Hodan Pharmacy', owed_cents: 0, overdue_cents: 0, available_cents: 10000, ...o },
    ] }) });
    const dlg = await openCartWithParacetamol(ME.pharmacy, credit({}));
    const radio = await within(dlg).findByLabelText(/Pay later \(credit\)/);
    expect(radio).toBeEnabled();
    expect(within(dlg).getByText('Available: $100.00 · pay within 30 days')).toBeInTheDocument();
    await user().click(within(dlg).getByLabelText('Close'));
  });

  it('pay-later is offered but disabled when the business has an overdue bill with that seller', async () => {
    sessionStorage.setItem('ch.delivery', JSON.stringify({ address: 'Hodan district', phone: '0612345678' }));
    const dlg = await openCartWithParacetamol(ME.pharmacy, { '/credit': () => json(200, { given: [], candidates: [], received: [
      { id: 1, seller_org_id: 7, buyer_org_id: 4, limit_cents: 10000, terms_days: 30, active: 1, other_name: 'H', owed_cents: 900, overdue_cents: 900, available_cents: 9100 },
    ] }) });
    expect(await within(dlg).findByLabelText(/Pay later \(credit\)/)).toBeDisabled();
    expect(within(dlg).getByText('You have an overdue payment with this seller.')).toBeInTheDocument();
  });

  it('Escape closes the cart', async () => {
    await openCartWithParacetamol(ME.customer);
    await user().keyboard('{Escape}');
    expect(screen.queryByRole('dialog')).toBeNull();
  });

  it('the quantity box always shows what will be ordered (clamped to stock)', async () => {
    const dlg = await openCartWithParacetamol(ME.customer);
    const box = within(dlg).getByLabelText('Paracetamol');
    await user().clear(box);
    await user().type(box, '99{Enter}');
    expect(box).toHaveValue(40); // stock is 40
    expect(JSON.parse(sessionStorage.getItem('ch.cart')!).lines[0].qty).toBe(40);
    await user().clear(box);
    await user().type(box, '0');
    await user().tab();
    expect(box).toHaveValue(1);
  });

  it('a placement error is also shown inside the cart dialog', async () => {
    sessionStorage.setItem('ch.delivery', JSON.stringify({ address: 'Hodan district', phone: '0612345678' }));
    const dlg = await openCartWithParacetamol(ME.customer, { '/orders': () => json(403, { error: 'seller is not verified' }) });
    await user().click(within(dlg).getByRole('button', { name: 'Place order' }));
    expect(await within(dlg).findByRole('alert')).toHaveTextContent(CH.errorText('seller is not verified', 'en'));
  });
});

describe('Shop (React): review fixes', () => {
  it('switching seller to an item that cannot be added leaves an honest, empty cart (no ghost lines, no empty order)', async () => {
    sessionStorage.setItem('ch.cart', JSON.stringify({ seller_org_id: 7, seller_name: 'Hodan Pharmacy', lines: [
      { listing_id: 11, name: 'Paracetamol', requires_prescription: false, unit_price_cents: 250, min_order_qty: 1, available: 40, qty: 2 },
    ] }));
    setup(ME.customer, { '/listings': () => json(200, [L({ id: 99, name: 'Bulk only', seller_org_id: 8, seller_name: 'Other', min_order_qty: 50, available: 10 })]) });
    renderShop();
    vi.spyOn(window, 'confirm').mockReturnValue(true);
    await user().click(within((await screen.findByText(/Bulk only/)).closest('li')!).getByRole('button', { name: 'Add to cart' }));
    expect(await screen.findByText('The minimum order is more than the stock.')).toBeInTheDocument();
    expect(screen.queryByTestId('cart-count')).toBeNull(); // cart button gone: cart really is empty
    expect(calls.some((c) => c.url === '/orders')).toBe(false);
  });

  it('a non-admin account without a business is sent to /login, not shown a broken page', async () => {
    setup({ user: { id: 1, email: 'x@x.so', name: 'X', role: 'owner' }, org: null });
    renderShop();
    await waitFor(() => expect(redirect).toHaveBeenCalledWith('/login'));
  });
});

