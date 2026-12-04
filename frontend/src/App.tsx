import type { ReactNode } from 'react';
import { Navigate, Route, Routes } from 'react-router';
import { useI18n } from './lib/i18n';
import { RequireSession } from './lib/session';
import { ToastProvider } from './lib/toast';
import { Login } from './pages/Login';
import { Register } from './pages/Register';
import { ShopPage } from './pages/Shop';
import { OrdersPage } from './pages/Orders';

/* Routes are relative to the /app/ base. Screens not migrated yet stay on the Blade UI. */
export function App() {
  return (
    <ToastProvider>
      <Routes>
        <Route path="/login" element={<Login />} />
        <Route path="/register" element={<Register />} />
        <Route path="/shop" element={<Authed><ShopPage /></Authed>} />
        <Route path="/orders" element={<Authed><OrdersPage /></Authed>} />
        <Route path="*" element={<Navigate to="/login" replace />} />
      </Routes>
    </ToastProvider>
  );
}

function Authed({ children }: { children: ReactNode }) {
  const { t, err } = useI18n();
  return (
    <RequireSession
      loading={<p className="p-8 text-center text-muted">{t('common.loading')}</p>}
      failed={(m) => <p role="alert" className="p-8 text-center text-red-700">{err(m)}</p>}
    >
      {children}
    </RequireSession>
  );
}
