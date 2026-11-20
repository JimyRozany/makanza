import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { CatalogSearchPage } from '@/features/search/components/CatalogSearchPage';
import { loadCatalogs } from '@/features/search/data';
import type { SearchQuery } from '@/features/search/search';
import { fetchPublicJson, type CatalogItem, type Paginated } from '@/lib/api/publicListings';
import { isLocale, siteCopy } from '@/lib/i18n';
import { absoluteUrl, alternatesFor } from '@/lib/site';

export const instant = false;

type PageProps = {
  params: Promise<{ locale: string; key: string }>;
  searchParams: Promise<SearchQuery>;
};

async function loadCategory(locale: string, key: string) {
  const body = await fetchPublicJson<Paginated<CatalogItem>>(
    '/property-types?per_page=200',
    locale,
  );
  return body?.data.find((type) => type.key === key) ?? null;
}

export async function generateMetadata({ params }: PageProps): Promise<Metadata> {
  const { locale, key } = await params;
  if (!isLocale(locale)) notFound();
  const category = await loadCategory(locale, key);
  const title = category
    ? locale === 'ar'
      ? `مساكن الطلاب: ${category.name}`
      : `Student homes: ${category.name}`
    : siteCopy(locale).catalog.categories;
  const description = category
    ? locale === 'ar'
      ? `تصفح مساكن الطلاب من فئة ${category.name}.`
      : `Browse student homes in the ${category.name} category.`
    : undefined;

  return {
    title,
    description,
    alternates: alternatesFor(locale, `/categories/${key}`),
    openGraph: {
      title,
      description,
      type: 'website',
      url: absoluteUrl(`/${locale}/categories/${key}`),
    },
  };
}

export default async function CategoryPage({ params, searchParams }: PageProps) {
  const [{ locale, key }, query] = await Promise.all([params, searchParams]);
  if (!isLocale(locale)) notFound();
  const category = await loadCategory(locale, key);
  if (!category) notFound();
  const t = siteCopy(locale);
  const catalogs = await loadCatalogs(locale);

  return (
    <CatalogSearchPage
      locale={locale}
      heading={`${t.catalog.categories}: ${category.name}`}
      basePath={`/${locale}/categories/${encodeURIComponent(category.key)}`}
      query={query}
      catalogs={catalogs}
      fixedInput={{ propertyTypeId: String(category.id) }}
      fixedParams={{ property_type_id: String(category.id) }}
    />
  );
}
