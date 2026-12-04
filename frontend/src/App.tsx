import { Navigate, Route, Routes } from 'react-router';
import { Login } from './pages/Login';
import { Register } from './pages/Register';

/* Routes are relative to the /app/ base. Screens not migrated yet stay on the Blade UI. */
export function App() {
  return (
    <Routes>
      <Route path="/login" element={<Login />} />
      <Route path="/register" element={<Register />} />
      <Route path="*" element={<Navigate to="/login" replace />} />
    </Routes>
  );
}
