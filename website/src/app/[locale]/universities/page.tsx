import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { CatalogIndexPage } from '@/features/search/components/CatalogIndexPage';
import { fetchPublicJson, type Paginated, type UniversityItem } from '@/lib/api/publicListings';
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
    title: t.footer.universities,
    description: t.catalog.universities,
    alternates: alternatesFor(locale, '/universities'),
  };
}

export default async function UniversitiesPage({
  params,
}: {
  params: Promise<{ locale: string }>;
}) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const t = siteCopy(locale);
  const body = await fetchPublicJson<Paginated<UniversityItem>>(
    '/universities?per_page=200',
    locale,
  );
  const items = (body?.data ?? [])
    .filter((university) => university.latitude !== null && university.longitude !== null)
    .map((university) => ({
      key: university.id,
      href: `/${locale}/universities/${university.id}`,
      label: university.name,
      meta: university.location?.name,
    }));

  return (
    <CatalogIndexPage
      locale={locale}
      heading={t.footer.universities}
      subtitle={t.catalog.universities}
      items={items}
    />
  );
}
