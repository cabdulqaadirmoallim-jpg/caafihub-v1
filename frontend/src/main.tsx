import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router';
import CH from 'virtual:ch-core';
import { App } from './App';
import { I18nProvider } from './lib/i18n';
import './index.css';

document.documentElement.lang = CH.lang();

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <BrowserRouter basename="/app">
      <I18nProvider>
        <App />
      </I18nProvider>
    </BrowserRouter>
  </StrictMode>,
);
