'use client';

import Link from 'next/link';
import { useParams } from 'next/navigation';
import { isLocale, siteCopy } from '@/lib/i18n';

export default function LocaleError({
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  const params = useParams<{ locale?: string }>();
  const locale = params.locale && isLocale(params.locale) ? params.locale : 'en';
  const t = siteCopy(locale).errors;

  return (
    <main className="mx-auto flex min-h-[60vh] max-w-2xl flex-col justify-center px-5 py-16">
      <h1 className="text-3xl font-semibold tracking-tight">{t.errorTitle}</h1>
      <p className="mt-3 text-slate-600">{t.errorBody}</p>
      <div className="mt-6 flex flex-wrap gap-3">
        <button
          onClick={reset}
          className="rounded-lg bg-emerald-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2"
        >
          {t.retry}
        </button>
        <Link
          href={`/${locale}`}
          className="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-medium text-slate-700 hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700"
        >
          {t.home}
        </Link>
      </div>
    </main>
  );
}
