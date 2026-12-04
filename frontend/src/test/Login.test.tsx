import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import CH from 'virtual:ch-core';
import { App } from '../App';
import { I18nProvider } from '../lib/i18n';

function json(status: number, body: unknown): Response {
  return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

function renderLogin() {
  return render(
    <MemoryRouter initialEntries={['/login']}>
      <I18nProvider><App /></I18nProvider>
    </MemoryRouter>,
  );
}

let redirect: ReturnType<typeof vi.fn>;
let fetchMock: ReturnType<typeof vi.fn>;

beforeEach(() => {
  // The shared core reads its environment through CH.env, exactly as in tests/js.
  CH.env.storage = localStorage;
  CH.env.cartStorage = sessionStorage;
  redirect = vi.fn();
  fetchMock = vi.fn();
  CH.env.redirect = redirect as never;
  CH.env.fetch = fetchMock as never;
});

describe('Login (React)', () => {
  it('defaults to Somali, from the shared dictionary', () => {
    renderLogin();
    expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent(CH.t('login.title', null, 'so'));
    expect(CH.lang()).toBe('so');
  });

  it('switches to English and remembers it under the same key as the Blade UI', async () => {
    renderLogin();
    await userEvent.click(screen.getByRole('button', { name: 'en' }));
    expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('Log in');
    expect(localStorage.getItem('ch.lang')).toBe('en');
  });

  it('validates before calling the server', async () => {
    renderLogin();
    await userEvent.click(screen.getByRole('button', { name: 'en' }));
    await userEvent.click(screen.getByRole('button', { name: 'Log in' }));
    expect(screen.getByRole('alert')).toHaveTextContent('Enter a valid email and your password.');
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('logs in through the shared core, stores the session and goes to the Blade dashboard', async () => {
    fetchMock.mockImplementation(async (url: string, opts: RequestInit) => {
      if (url === '/auth/login') {
        expect(opts.method).toBe('POST');
        expect(JSON.parse(String(opts.body))).toEqual({ email: 'pharma@x.so', password: 'correct-horse-1' });
        return json(200, { token: 'T', refresh_token: 'R', expires_in: 3600 });
      }
      if (url === '/me') {
        expect((opts.headers as Record<string, string>).Authorization).toBe('Bearer T');
        return json(200, { user: { id: 1, email: 'pharma@x.so', name: 'A', role: 'owner' }, org: { id: 2, name: 'P', org_type: 'retailer', status: 'verified', business_kind: 'pharmacy' } });
      }
      throw new Error('unexpected ' + url);
    });
    renderLogin();
    await userEvent.type(screen.getByLabelText(/email/i), '  pharma@x.so ');
    await userEvent.type(screen.getByLabelText(/^password$/i), 'correct-horse-1');
    await userEvent.click(screen.getByRole('button', { name: CH.t('login.submit', null, 'so') }));
    await waitFor(() => expect(redirect).toHaveBeenCalledWith('/retailer'));
    expect(localStorage.getItem('ch.token')).toBe('T');
    expect(localStorage.getItem('ch.refresh')).toBe('R');
  });

  it('shows the translated server error on wrong credentials and keeps no session', async () => {
    fetchMock.mockResolvedValue(json(401, { error: 'Wrong email or password' }));
    renderLogin();
    await userEvent.click(screen.getByRole('button', { name: 'en' }));
    await userEvent.type(screen.getByLabelText(/email/i), 'a@x.so');
    await userEvent.type(screen.getByLabelText(/^password$/i), 'nope-nope-1');
    await userEvent.click(screen.getByRole('button', { name: 'Log in' }));
    expect(await screen.findByRole('alert')).toHaveTextContent(CH.errorText('Wrong email or password', 'en'));
    expect(redirect).not.toHaveBeenCalled();
    expect(localStorage.getItem('ch.token')).toBeNull();
  });

  it('sends an already logged-in user to their dashboard', async () => {
    localStorage.setItem('ch.token', 'OLD');
    fetchMock.mockResolvedValue(json(200, { user: { id: 1, email: 'c@x.so', name: 'C', role: 'owner' }, org: { id: 3, name: 'C', org_type: 'customer', status: 'verified' } }));
    renderLogin();
    await waitFor(() => expect(redirect).toHaveBeenCalledWith('/customer'));
  });

  it('clears an expired session it cannot refresh, and stays on the login screen', async () => {
    localStorage.setItem('ch.token', 'OLD');
    localStorage.setItem('ch.refresh', 'DEAD');
    fetchMock.mockResolvedValue(json(401, { error: 'Invalid or expired token' }));
    renderLogin();
    await waitFor(() => expect(localStorage.getItem('ch.token')).toBeNull());
    expect(localStorage.getItem('ch.refresh')).toBeNull();
    expect(fetchMock).toHaveBeenCalledWith('/auth/refresh', expect.objectContaining({ method: 'POST' }));
    expect(screen.getByRole('heading', { level: 1 })).toBeInTheDocument();
  });

  it('unknown /app paths go to the login screen', () => {
    render(<MemoryRouter initialEntries={['/nowhere']}><I18nProvider><App /></I18nProvider></MemoryRouter>);
    expect(screen.getByRole('heading', { level: 1 })).toBeInTheDocument();
  });
});
