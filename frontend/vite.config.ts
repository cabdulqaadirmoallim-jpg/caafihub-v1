/// <reference types="vitest/config" />
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { defineConfig, type Plugin } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

/*
 * The business-rule layer is SHARED with the live Blade UI: public/assets/js/core.js (+ i18n.js).
 * Those files are UMD/CommonJS and already covered by tests/js. This plugin exposes them to React as
 * `virtual:ch-core` without copying them, so both UIs always run the exact same rules and texts.
 */
const sharedDir = fileURLToPath(new URL('../public/assets/js/', import.meta.url));
const ID = 'virtual:ch-core';

function chShared(): Plugin {
  return {
    name: 'caafihub-shared-core',
    resolveId(id) { return id === ID ? '\0' + ID : null; },
    load(id) {
      if (id !== '\0' + ID) return null;
      const i18nPath = sharedDir + 'i18n.js';
      const corePath = sharedDir + 'core.js';
      this.addWatchFile(i18nPath);
      this.addWatchFile(corePath);
      const wrap = (src: string, requireExpr: string) =>
        `(function () { const module = { exports: {} }; const exports = module.exports; const require = ${requireExpr};\n${src}\nreturn module.exports; })()`;
      return [
        `const __dict = ${wrap(readFileSync(i18nPath, 'utf8'), '() => { throw new Error("no require"); }')};`,
        `const __core = ${wrap(readFileSync(corePath, 'utf8'), '() => __dict')};`,
        'export default __core;',
      ].join('\n');
    },
  };
}

// Laravel API paths the dev server forwards to `php artisan serve` (default http://127.0.0.1:8000).
const api = process.env.CAAFIHUB_API ?? 'http://127.0.0.1:8000';
const proxied = ['/auth', '/me', '/meta', '/medicines', '/listings', '/my', '/orders', '/credit', '/admin', '/up'];

export default defineConfig({
  base: '/app/', // served under /app/ so it can run next to the Blade pages without clashing
  plugins: [chShared(), react(), tailwindcss()],
  server: { proxy: Object.fromEntries(proxied.map((p) => [p, api])) },
  build: { outDir: 'dist', sourcemap: false },
  test: {
    environment: 'jsdom',
    setupFiles: ['./src/test/setup.ts'],
    css: false,
  },
});
