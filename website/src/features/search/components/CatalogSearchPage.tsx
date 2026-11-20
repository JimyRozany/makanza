import Link from 'next/link';
import type { ReactNode } from 'react';
import { SiteFooter } from '@/components/site/SiteFooter';
import { SiteHeader, SkipLink } from '@/components/site/SiteHeader';
import { ListingCard } from '@/features/search/components/ListingCard';
import { Pagination } from '@/features/search/components/Pagination';
import { SearchFilters } from '@/features/search/components/SearchFilters';
import { searchListings, type CatalogData } from '@/features/search/data';
import {
  searchInputFromQuery,
  type ListingSearchInput,
  type SearchQuery,
} from '@/features/search/search';
import type { Locale } from '@/lib/i18n';
import { siteCopy } from '@/lib/i18n';

export async function CatalogSearchPage({
  locale,
  heading,
  subtitle,
  basePath,
  query,
  catalogs,
  fixedInput,
  fixedParams,
  children,
}: {
  locale: Locale;
  heading: string;
  subtitle?: string;
  basePath: string;
  query: SearchQuery;
  catalogs: CatalogData;
  fixedInput: Partial<ListingSearchInput>;
  fixedParams: Record<string, string>;
  children?: ReactNode;
}) {
  const t = siteCopy(locale);
  const result = await searchListings(locale, { ...searchInputFromQuery(query), ...fixedInput });

  return (
    <div className="min-h-screen bg-[#f7f8f5] text-slate-900">
      <SkipLink locale={locale} />
      <SiteHeader locale={locale} />
      <main id="main">
        <section className="mx-auto max-w-7xl px-5 pb-10 pt-8 sm:px-8">
          <Link
            href={`/${locale}`}
            className="text-sm font-medium text-emerald-900 focus:outline-none focus-visible:underline"
          >
            ← {t.catalog.backHome}
          </Link>
          <h1 className="mt-4 text-3xl font-semibold tracking-tight sm:text-4xl">{heading}</h1>
          {subtitle && <p className="mt-3 max-w-2xl text-lg text-slate-600">{subtitle}</p>}
          {children}
          <SearchFilters
            locale={locale}
            actionPath={basePath}
            query={query}
            catalogs={catalogs}
            fixed={fixedParams}
          />
        </section>

        <section className="mx-auto max-w-7xl px-5 pb-20 sm:px-8" aria-labelledby="catalog-results">
          <div className="mb-6">
            <h2 id="catalog-results" className="text-2xl font-semibold tracking-tight">
              {t.home.latest}
            </h2>
            <p className="mt-1 text-sm text-slate-600" aria-live="polite">
              {result ? `${result.meta.total} ${t.catalog.homes}` : t.catalog.unavailable}
            </p>
          </div>

          {!result ? (
            <p className="rounded-2xl bg-white p-8 text-slate-600 ring-1 ring-slate-200">
              {t.catalog.unavailable}
            </p>
          ) : result.data.length === 0 ? (
            <p className="rounded-2xl bg-white p-8 text-slate-600 ring-1 ring-slate-200">
              {t.catalog.noResults}
            </p>
          ) : (
            <>
              <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                {result.data.map((listing) => (
                  <ListingCard key={listing.id} listing={listing} locale={locale} />
                ))}
              </div>
              <Pagination
                locale={locale}
                basePath={basePath}
                query={query}
                currentPage={result.meta.current_page}
                lastPage={result.meta.last_page}
              />
            </>
          )}
        </section>
      </main>
      <SiteFooter locale={locale} />
    </div>
  );
}
