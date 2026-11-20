import Link from 'next/link';
import type { ReactNode } from 'react';
import { SiteFooter } from '@/components/site/SiteFooter';
import { SiteHeader, SkipLink } from '@/components/site/SiteHeader';
import type { Locale } from '@/lib/i18n';
import { siteCopy } from '@/lib/i18n';

export function CatalogIndexPage({
  locale,
  heading,
  subtitle,
  items,
  children,
}: {
  locale: Locale;
  heading: string;
  subtitle?: string;
  items: Array<{ key: string | number; href: string; label: string; meta?: string }>;
  children?: ReactNode;
}) {
  const t = siteCopy(locale);

  return (
    <div className="min-h-screen bg-[#f7f8f5] text-slate-900">
      <SkipLink locale={locale} />
      <SiteHeader locale={locale} />
      <main id="main" className="mx-auto max-w-5xl px-5 pb-20 pt-8 sm:px-8">
        <Link
          href={`/${locale}`}
          className="text-sm font-medium text-emerald-900 focus:outline-none focus-visible:underline"
        >
          ← {t.catalog.backHome}
        </Link>
        <h1 className="mt-4 text-3xl font-semibold tracking-tight sm:text-4xl">{heading}</h1>
        {subtitle && <p className="mt-3 max-w-2xl text-lg text-slate-600">{subtitle}</p>}
        {children}
        {items.length === 0 ? (
          <p className="mt-8 rounded-2xl bg-white p-8 text-slate-600 ring-1 ring-slate-200">
            {t.catalog.unavailable}
          </p>
        ) : (
          <ul className="mt-8 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {items.map((item) => (
              <li key={item.key}>
                <Link
                  href={item.href}
                  className="block rounded-xl bg-white px-4 py-3 ring-1 ring-slate-200 hover:ring-emerald-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700"
                >
                  <span className="font-medium">{item.label}</span>
                  {item.meta && (
                    <span className="mt-0.5 block text-sm text-slate-500">{item.meta}</span>
                  )}
                </Link>
              </li>
            ))}
          </ul>
        )}
      </main>
      <SiteFooter locale={locale} />
    </div>
  );
}
