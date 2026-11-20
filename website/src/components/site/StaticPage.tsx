import type { ReactNode } from 'react';
import { SiteFooter } from '@/components/site/SiteFooter';
import { SiteHeader, SkipLink } from '@/components/site/SiteHeader';
import type { Locale } from '@/lib/i18n';

export function StaticPage({
  locale,
  pathAfterLocale,
  title,
  intro,
  children,
}: {
  locale: Locale;
  pathAfterLocale: string;
  title: string;
  intro?: string;
  children: ReactNode;
}) {
  return (
    <div className="min-h-screen bg-[#f7f8f5] text-slate-900">
      <SkipLink locale={locale} />
      <SiteHeader locale={locale} pathAfterLocale={pathAfterLocale} />
      <main id="main" className="mx-auto max-w-3xl px-5 pb-20 sm:px-8">
        <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">{title}</h1>
        {intro && <p className="mt-4 text-lg leading-8 text-slate-600">{intro}</p>}
        <div className="mt-8 space-y-5">{children}</div>
      </main>
      <SiteFooter locale={locale} />
    </div>
  );
}

export function StaticSection({ heading, children }: { heading: string; children: ReactNode }) {
  return (
    <section className="rounded-2xl bg-white p-6 ring-1 ring-slate-200">
      <h2 className="text-lg font-semibold">{heading}</h2>
      <div className="mt-3 space-y-3 leading-7 text-slate-600">{children}</div>
    </section>
  );
}
