import Link from 'next/link';
import type { Locale } from '@/lib/i18n';
import { siteCopy } from '@/lib/i18n';

export function SiteHeader({
  locale,
  pathAfterLocale = '',
  showActions = true,
}: {
  locale: Locale;
  pathAfterLocale?: string;
  showActions?: boolean;
}) {
  const t = siteCopy(locale);
  const otherLocale: Locale = locale === 'ar' ? 'en' : 'ar';

  return (
    <header className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-5 py-5 sm:px-8">
      <Link
        href={`/${locale}`}
        className="text-2xl font-bold tracking-tight text-emerald-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2"
      >
        {t.brand}
      </Link>
      <nav aria-label={t.brand} className="flex items-center gap-3 text-sm font-medium sm:gap-6">
        {showActions && (
          <>
            <Link
              href="/login"
              className="text-slate-700 hover:text-emerald-800 focus:outline-none focus-visible:underline"
            >
              {t.nav.signIn}
            </Link>
            <Link
              href="/register"
              className="rounded-full bg-emerald-900 px-4 py-2.5 text-white hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2"
            >
              {t.nav.listHome}
            </Link>
          </>
        )}
        <Link
          href={`/${otherLocale}${pathAfterLocale}`}
          lang={otherLocale}
          className="rounded-full border border-slate-300 px-3 py-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2"
        >
          <span className="sr-only">{t.nav.languageLabel} </span>
          {t.nav.language}
        </Link>
      </nav>
    </header>
  );
}

export function SkipLink({ locale }: { locale: Locale }) {
  return (
    <a
      href="#main"
      className="sr-only focus:not-sr-only focus:absolute focus:start-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:text-emerald-900 focus:ring-2 focus:ring-emerald-700"
    >
      {siteCopy(locale).skipToContent}
    </a>
  );
}
