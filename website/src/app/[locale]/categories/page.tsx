import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { CatalogIndexPage } from '@/features/search/components/CatalogIndexPage';
import { fetchPublicJson, type CatalogItem, type Paginated } from '@/lib/api/publicListings';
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
    title: t.footer.categories,
    description: t.catalog.categories,
    alternates: alternatesFor(locale, '/categories'),
  };
}

export default async function CategoriesPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const t = siteCopy(locale);
  const body = await fetchPublicJson<Paginated<CatalogItem>>(
    '/property-types?per_page=200',
    locale,
  );
  const items = (body?.data ?? []).map((type) => ({
    key: type.id,
    href: `/${locale}/categories/${encodeURIComponent(type.key)}`,
    label: type.name,
  }));

  return (
    <CatalogIndexPage
      locale={locale}
      heading={t.footer.categories}
      subtitle={t.catalog.categories}
      items={items}
    />
  );
}
