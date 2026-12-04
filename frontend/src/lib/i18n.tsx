import { createContext, useCallback, useContext, useMemo, useState, type ReactNode } from 'react';
import CH, { type Lang } from 'virtual:ch-core';

/* Same dictionary, same storage key ('ch.lang') and same default (Somali) as the Blade UI. */
interface I18n {
  lang: Lang;
  t: (key: string, params?: Record<string, string | number>) => string;
  err: (message: unknown) => string;
  setLang: (l: Lang) => void;
}

const Ctx = createContext<I18n | null>(null);

export function I18nProvider({ children }: { children: ReactNode }) {
  const [lang, setLangState] = useState<Lang>(() => CH.lang());
  const setLang = useCallback((l: Lang) => {
    CH.setLang(l);
    document.documentElement.lang = l;
    setLangState(l);
  }, []);
  const value = useMemo<I18n>(() => ({
    lang,
    setLang,
    t: (key, params) => CH.t(key, params ?? null, lang),
    err: (message) => CH.errorText(message, lang),
  }), [lang, setLang]);
  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

export function useI18n(): I18n {
  const v = useContext(Ctx);
  if (!v) throw new Error('useI18n must be used inside <I18nProvider>');
  return v;
}
