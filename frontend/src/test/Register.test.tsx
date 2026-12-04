import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import CH from 'virtual:ch-core';
import { App } from '../App';
import { I18nProvider } from '../lib/i18n';

const json = (status: number, body: unknown) => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
const ALL_TYPES = ['customer', 'retailer', 'wholesaler', 'distributor', 'manufacturer'];

let redirect: ReturnType<typeof vi.fn>;
let fetchMock: ReturnType<typeof vi.fn>;
let registered: Record<string, unknown> | null;

/** Fake API: org types, register, login, me. Records the register body. */
function api(opts: { types?: string[]; registerStatus?: number; registerError?: string; meOrg?: Record<string, unknown> } = {}) {
  registered = null;
  fetchMock.mockImplementation(async (url: string, init: RequestInit) => {
    if (url === '/meta/org-types') return json(200, { org_types: opts.types ?? ALL_TYPES, business_kinds: ['pharmacy', 'clinic'] });
    if (url === '/auth/register') {
      registered = JSON.parse(String(init.body));
      return opts.registerStatus ? json(opts.registerStatus, { error: opts.registerError }) : json(201, { user_id: 1, org_id: 2 });
    }
    if (url === '/auth/login') return json(200, { token: 'T', refresh_token: 'R', expires_in: 3600 });
    if (url === '/me') return json(200, { user: { id: 1, email: 'x', name: 'x', role: 'owner' }, org: opts.meOrg ?? { id: 2, name: 'O', org_type: 'customer', status: 'verified' } });
    throw new Error('unexpected ' + url);
  });
}

function renderAt(path: string) {
  localStorage.setItem('ch.lang', 'en');
  return render(<MemoryRouter initialEntries={[path]}><I18nProvider><App /></I18nProvider></MemoryRouter>);
}
const user = () => userEvent.setup();
const typeInto = async (label: RegExp | string, value: string) => user().type(screen.getByLabelText(label), value);

beforeEach(() => {
  CH.env.storage = localStorage;
  CH.env.cartStorage = sessionStorage;
  redirect = vi.fn();
  fetchMock = vi.fn();
  CH.env.redirect = redirect as never;
  CH.env.fetch = fetchMock as never;
});

describe('Register (React)', () => {
  it('only offers the account types the server allows', async () => {
    api({ types: ['customer', 'retailer', 'wholesaler'] });
    renderAt('/register');
    expect(await screen.findByRole('button', { name: /Pharmacy/ })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Clinic/ })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Manufacturer/ })).toBeNull();
    expect(screen.queryByRole('button', { name: /Distributor/ })).toBeNull();
  });

  it('customer: 2 steps, sends the same body as the Blade wizard, logs in and goes to the dashboard', async () => {
    api();
    renderAt('/register');
    await user().click(await screen.findByRole('button', { name: /I buy medicines for myself/ }));
    await user().click(screen.getByRole('button', { name: 'Create account' }));
    expect(screen.getByRole('alert')).toHaveTextContent('Enter your name.');
    await typeInto('Your full name', '  Hodan Ali ');
    await typeInto('Email', 'hodan@x.so');
    await typeInto(/^Password/, 'correct-horse-1');
    await typeInto('Repeat password', 'correct-horse-2');
    await user().click(screen.getByRole('button', { name: 'Create account' }));
    expect(screen.getByRole('alert')).toHaveTextContent('The two passwords do not match.');
    await user().clear(screen.getByLabelText('Repeat password'));
    await typeInto('Repeat password', 'correct-horse-1');
    await user().click(screen.getByRole('button', { name: 'Create account' }));
    await waitFor(() => expect(redirect).toHaveBeenCalledWith('/customer'));
    expect(registered).toEqual({ org_type: 'customer', org_name: 'Hodan Ali', name: 'Hodan Ali', email: 'hodan@x.so', password: 'correct-horse-1' });
    expect(localStorage.getItem('ch.token')).toBe('T');
  });

  it('pharmacy: 3 steps with business checks, sends business_kind and location', async () => {
    api({ meOrg: { id: 2, name: 'P', org_type: 'retailer', status: 'pending', business_kind: 'pharmacy' } });
    renderAt('/register');
    await user().click(await screen.findByRole('button', { name: /I run a pharmacy/ }));
    await user().click(screen.getByRole('button', { name: 'Next' }));
    expect(screen.getByRole('alert')).toHaveTextContent('Enter the business name.');
    await typeInto('Business name', 'Hodan Pharmacy');
    await user().click(screen.getByRole('button', { name: 'Next' }));
    expect(screen.getByRole('alert')).toHaveTextContent('Enter the business licence number.');
    await typeInto(/Licence number/, 'LIC-77');
    await typeInto('City', 'M');
    await typeInto('District', 'Hodan');
    await user().click(screen.getByRole('button', { name: 'Next' }));
    expect(screen.getByRole('alert')).toHaveTextContent('Enter the city and district');
    await typeInto('City', 'ogadishu');
    await user().click(screen.getByRole('button', { name: 'Next' }));
    await typeInto('Your name (contact person)', 'Ayaan');
    await typeInto('Email', 'ayaan@x.so');
    await typeInto(/^Password/, 'short');
    await typeInto('Repeat password', 'short');
    await user().click(screen.getByRole('button', { name: 'Create account' }));
    expect(screen.getByRole('alert')).toHaveTextContent('at least 8 characters');
    // back keeps what was typed
    await user().click(screen.getByRole('button', { name: 'Back' }));
    expect(screen.getByLabelText('Business name')).toHaveValue('Hodan Pharmacy');
    await user().click(screen.getByRole('button', { name: 'Next' }));
    await user().clear(screen.getByLabelText(/^Password/));
    await user().clear(screen.getByLabelText('Repeat password'));
    await typeInto(/^Password/, 'correct-horse-1');
    await typeInto('Repeat password', 'correct-horse-1');
    await user().click(screen.getByRole('button', { name: 'Create account' }));
    await waitFor(() => expect(redirect).toHaveBeenCalledWith('/retailer'));
    expect(registered).toEqual({
      org_type: 'retailer', business_kind: 'pharmacy', org_name: 'Hodan Pharmacy', license_no: 'LIC-77',
      city: 'Mogadishu', district: 'Hodan', name: 'Ayaan', email: 'ayaan@x.so', password: 'correct-horse-1',
    });
  });

  it('deep link ?type=manufacturer preselects it (allowed by the server)', async () => {
    api();
    renderAt('/register?type=manufacturer');
    expect(await screen.findByLabelText('Business name')).toBeInTheDocument();
    expect(screen.getByRole('list', { name: 'steps' }).children).toHaveLength(3);
  });

  it('ignores a deep link to a type the server does not allow', async () => {
    api({ types: ['customer', 'retailer'] });
    renderAt('/register?type=manufacturer');
    expect(await screen.findByRole('button', { name: /I buy medicines for myself/ })).toBeInTheDocument();
    expect(screen.queryByLabelText('Business name')).toBeNull();
  });

  it('shows the translated server error (duplicate email) and does not log in', async () => {
    api({ registerStatus: 409, registerError: 'email or license_no already registered' });
    renderAt('/register?type=customer');
    await screen.findByLabelText('Your full name');
    await typeInto('Your full name', 'Dup');
    await typeInto('Email', 'dup@x.so');
    await typeInto(/^Password/, 'correct-horse-1');
    await typeInto('Repeat password', 'correct-horse-1');
    await user().click(screen.getByRole('button', { name: 'Create account' }));
    const shown = CH.errorText('email or license_no already registered', 'en');
    expect(shown).not.toBe('email or license_no already registered'); // a real translation exists
    expect(await screen.findByRole('alert')).toHaveTextContent(shown);
    expect(redirect).not.toHaveBeenCalled();
    expect(fetchMock).not.toHaveBeenCalledWith('/auth/login', expect.anything());
  });

  it('login and register link to each other inside the React app', async () => {
    api();
    renderAt('/login');
    await user().click(screen.getByRole('link', { name: 'Create account' }));
    expect(await screen.findByRole('heading', { name: 'Create your account' })).toBeInTheDocument();
    await user().click(screen.getByRole('link', { name: 'Log in' }));
    expect(screen.getByRole('heading', { name: 'Log in' })).toBeInTheDocument();
  });
});
