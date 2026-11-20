import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { CatalogSearchPage } from '@/features/search/components/CatalogSearchPage';
import { loadCatalogs } from '@/features/search/data';
import type { SearchQuery } from '@/features/search/search';
import { fetchPublicJson, type LocationDetail } from '@/lib/api/publicListings';
import { isLocale, siteCopy } from '@/lib/i18n';
import { absoluteUrl, alternatesFor } from '@/lib/site';

export const instant = false;

type PageProps = {
  params: Promise<{ locale: string; id: string }>;
  searchParams: Promise<SearchQuery>;
};

async function loadCity(locale: string, id: string) {
  if (!/^\d+$/.test(id)) return null;
  const body = await fetchPublicJson<{ data: LocationDetail }>(`/locations/${id}`, locale);
  return body?.data ?? null;
}

export async function generateMetadata({ params }: PageProps): Promise<Metadata> {
  const { locale, id } = await params;
  if (!isLocale(locale)) notFound();
  const city = await loadCity(locale, id);
  const title = city
    ? locale === 'ar'
      ? `مساكن الطلاب في ${city.name}`
      : `Student homes in ${city.name}`
    : siteCopy(locale).catalog.cities;
  const description = city
    ? locale === 'ar'
      ? `تصفح مساكن الطلاب المتاحة في ${city.name}.`
      : `Browse available student homes in ${city.name}.`
    : undefined;

  return {
    title,
    description,
    alternates: alternatesFor(locale, `/cities/${id}`),
    openGraph: { title, description, type: 'website', url: absoluteUrl(`/${locale}/cities/${id}`) },
  };
}

export default async function CityPage({ params, searchParams }: PageProps) {
  const [{ locale, id }, query] = await Promise.all([params, searchParams]);
  if (!isLocale(locale)) notFound();
  const city = await loadCity(locale, id);
  if (!city) notFound();
  const t = siteCopy(locale);
  const catalogs = await loadCatalogs(locale);

  return (
    <CatalogSearchPage
      locale={locale}
      heading={`${t.catalog.cities}: ${city.name}`}
      subtitle={city.path.map((node) => node.name).join(' › ')}
      basePath={`/${locale}/cities/${city.id}`}
      query={query}
      catalogs={catalogs}
      fixedInput={{ locationId: String(city.id) }}
      fixedParams={{ location_id: String(city.id) }}
    />
  );
}
