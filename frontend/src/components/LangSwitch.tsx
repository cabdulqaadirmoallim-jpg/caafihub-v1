import { useI18n } from '../lib/i18n';

/* Somali / English toggle, same behaviour as resources/views/partials/lang.blade.php. */
export function LangSwitch() {
  const { lang, setLang, t } = useI18n();
  return (
    <div role="group" aria-label={t('common.language')} className="inline-flex rounded-lg border border-line p-0.5 text-sm">
      {(['so', 'en'] as const).map((l) => (
        <button
          key={l}
          type="button"
          aria-pressed={lang === l}
          onClick={() => setLang(l)}
          className={`rounded-md px-2.5 py-1 font-semibold uppercase ${lang === l ? 'bg-brand text-white' : 'text-muted hover:text-ink'}`}
        >
          {l}
        </button>
      ))}
    </div>
  );
}
