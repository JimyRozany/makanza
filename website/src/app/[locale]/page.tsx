import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { SiteHeader, SkipLink } from '@/components/site/SiteHeader';
import { SiteFooter } from '@/components/site/SiteFooter';
import { ListingCard } from '@/features/search/components/ListingCard';
import { Pagination } from '@/features/search/components/Pagination';
import { SearchFilters } from '@/features/search/components/SearchFilters';
import { loadCatalogs, searchListings } from '@/features/search/data';
import { searchInputFromQuery, type SearchQuery } from '@/features/search/search';
import { isLocale, siteCopy } from '@/lib/i18n';
import { alternatesFor, siteName } from '@/lib/site';

export const instant = false;

type PageProps = {
  params: Promise<{ locale: string }>;
  searchParams: Promise<SearchQuery>;
};

export async function generateMetadata({ params }: PageProps): Promise<Metadata> {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const title = locale === 'ar' ? 'سكن الطلاب | مكانزة' : 'Student homes | Makanza';
  const description =
    locale === 'ar'
      ? 'ابحث عن مساكن مناسبة للطلاب بالقرب من جامعتك: غرف وأسرّة وشقق بأسعار وإيجارات مرنة.'
      : 'Find student-friendly homes near your campus: rooms, beds and apartments with flexible rents.';

  return {
    title,
    description,
    alternates: alternatesFor(locale),
    openGraph: { title, description, type: 'website', siteName: siteName(locale) },
  };
}

export default async function HomePage({ params, searchParams }: PageProps) {
  const [{ locale }, query] = await Promise.all([params, searchParams]);
  if (!isLocale(locale)) notFound();
  const t = siteCopy(locale);
  const [catalogs, result] = await Promise.all([
    loadCatalogs(locale),
    searchListings(locale, searchInputFromQuery(query)),
  ]);

  return (
    <div className="min-h-screen bg-[#f7f8f5] text-slate-900">
      <SkipLink locale={locale} />
      <SiteHeader locale={locale} />
      <main id="main">
        <section className="mx-auto max-w-7xl px-5 pb-14 pt-10 sm:px-8 sm:pt-16">
          <div className="max-w-3xl">
            <p className="mb-4 text-sm font-semibold uppercase tracking-[0.18em] text-emerald-800">
              {t.home.eyebrow}
            </p>
            <h1 className="text-4xl font-semibold leading-tight tracking-tight sm:text-6xl">
              {t.home.title}
            </h1>
            <p className="mt-5 max-w-2xl text-lg leading-8 text-slate-600">{t.home.subtitle}</p>
          </div>
          <SearchFilters
            locale={locale}
            actionPath={`/${locale}`}
            query={query}
            catalogs={catalogs}
          />
        </section>

        <section className="mx-auto max-w-7xl px-5 pb-20 sm:px-8" aria-labelledby="results-heading">
          <div className="mb-6 flex items-end justify-between gap-4">
            <div>
              <h2 id="results-heading" className="text-2xl font-semibold tracking-tight">
                {t.home.latest}
              </h2>
              <p className="mt-1 text-sm text-slate-600" aria-live="polite">
                {result ? `${result.meta.total} ${t.home.results}` : t.home.unavailable}
              </p>
            </div>
          </div>

          {!result ? (
            <p className="rounded-2xl bg-white p-8 text-slate-600 ring-1 ring-slate-200">
              {t.home.unavailable}
            </p>
          ) : result.data.length === 0 ? (
            <p className="rounded-2xl bg-white p-8 text-slate-600 ring-1 ring-slate-200">
              {t.home.empty}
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
                basePath={`/${locale}`}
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
