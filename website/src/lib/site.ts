import type { Metadata } from 'next';
import type { Locale } from '@/lib/i18n';

const fallbackUrl = 'http://localhost:3000';

export function siteUrl(): string {
  return (process.env.NEXT_PUBLIC_SITE_URL || fallbackUrl).replace(/\/+$/, '');
}

export function absoluteUrl(path: string): string {
  return new URL(path.startsWith('/') ? path : `/${path}`, `${siteUrl()}/`).toString();
}

/** Path after the locale segment, e.g. `''`, `/listings/slug`, `/about`. */
export function localizedPath(locale: Locale, path = ''): string {
  return `/${locale}${path}`;
}

/** Canonical + hreflang links for one locale; `metadataBase` in the root layout resolves them. */
export function alternatesFor(
  locale: Locale,
  pathAfterLocale = '',
): NonNullable<Metadata['alternates']> {
  const normalized =
    pathAfterLocale && !pathAfterLocale.startsWith('/') ? `/${pathAfterLocale}` : pathAfterLocale;
  return {
    canonical: `/${locale}${normalized}`,
    languages: {
      en: `/en${normalized}`,
      ar: `/ar${normalized}`,
      'x-default': `/en${normalized}`,
    },
  };
}

export function siteName(locale: Locale): string {
  return locale === 'ar' ? 'مكانزة' : 'Makanza';
}
