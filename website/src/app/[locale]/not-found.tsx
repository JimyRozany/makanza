'use client';

import Link from 'next/link';
import { useParams } from 'next/navigation';
import { isLocale, siteCopy } from '@/lib/i18n';

export default function LocaleNotFound() {
  const params = useParams<{ locale?: string }>();
  const locale = params.locale && isLocale(params.locale) ? params.locale : 'en';
  const t = siteCopy(locale).errors;

  return (
    <main className="mx-auto flex min-h-[60vh] max-w-2xl flex-col justify-center px-5 py-16">
      <p className="text-sm font-semibold text-emerald-800">404</p>
      <h1 className="mt-2 text-3xl font-semibold tracking-tight">{t.notFoundTitle}</h1>
      <p className="mt-3 text-slate-600">{t.notFoundBody}</p>
      <Link
        href={`/${locale}`}
        className="mt-6 w-fit rounded-lg bg-emerald-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2"
      >
        {t.home}
      </Link>
    </main>
  );
}
