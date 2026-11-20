import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { CatalogIndexPage } from '@/features/search/components/CatalogIndexPage';
import { fetchPublicJson, type LocationItem, type Paginated } from '@/lib/api/publicListings';
import { isLocale, siteCopy } from '@/lib/i18n';
import { alternatesFor } from '@/lib/site';

export const instant = false;

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const t = siteCopy(locale);
  return {
    title: t.footer.cities,
    description: t.catalog.cities,
    alternates: alternatesFor(locale, '/cities'),
  };
}

export default async function CitiesPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const t = siteCopy(locale);
  const body = await fetchPublicJson<Paginated<LocationItem>>(
    '/locations?filter[type]=city&per_page=200',
    locale,
  );
  const items = (body?.data ?? []).map((city) => ({
    key: city.id,
    href: `/${locale}/cities/${city.id}`,
    label: city.name,
  }));

  return (
    <CatalogIndexPage
      locale={locale}
      heading={t.footer.cities}
      subtitle={t.catalog.cities}
      items={items}
    />
  );
}
