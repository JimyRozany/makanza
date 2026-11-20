import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { CatalogSearchPage } from '@/features/search/components/CatalogSearchPage';
import { loadCatalogs } from '@/features/search/data';
import type { SearchQuery } from '@/features/search/search';
import { fetchPublicJson, type UniversityItem } from '@/lib/api/publicListings';
import { isLocale, siteCopy, type Locale } from '@/lib/i18n';
import { absoluteUrl, alternatesFor } from '@/lib/site';

export const instant = false;

type PageProps = {
  params: Promise<{ locale: string; id: string }>;
  searchParams: Promise<SearchQuery>;
};

async function loadUniversity(locale: string, id: string) {
  if (!/^\d+$/.test(id)) return null;
  const body = await fetchPublicJson<{ data: UniversityItem }>(`/universities/${id}`, locale);
  return body?.data ?? null;
}

export async function generateMetadata({ params }: PageProps): Promise<Metadata> {
  const { locale, id } = await params;
  if (!isLocale(locale)) notFound();
  const university = await loadUniversity(locale, id);
  const title = university
    ? locale === 'ar'
      ? `مساكن قرب ${university.name}`
      : `Student homes near ${university.name}`
    : siteCopy(locale).catalog.universities;
  const description = university
    ? locale === 'ar'
      ? `مساكن طلاب قريبة من ${university.name}.`
      : `Student homes within reach of ${university.name}.`
    : undefined;

  return {
    title,
    description,
    alternates: alternatesFor(locale, `/universities/${id}`),
    openGraph: {
      title,
      description,
      type: 'website',
      url: absoluteUrl(`/${locale}/universities/${id}`),
    },
  };
}

export default async function UniversityPage({ params, searchParams }: PageProps) {
  const [{ locale, id }, query] = await Promise.all([params, searchParams]);
  if (!isLocale(locale)) notFound();
  const university = await loadUniversity(locale, id);
  if (!university) notFound();
  const t = siteCopy(locale);
  const catalogs = await loadCatalogs(locale);
  const canSearch = university.latitude !== null && university.longitude !== null;

  if (!canSearch) {
    return (
      <div className="min-h-screen bg-[#f7f8f5] text-slate-900">
        <main id="main" className="mx-auto max-w-3xl px-5 py-10 sm:px-8">
          <h1 className="text-3xl font-semibold tracking-tight">{university.name}</h1>
          <p className="mt-4 rounded-2xl bg-white p-6 text-slate-600 ring-1 ring-slate-200">
            {t.catalog.unavailable}
          </p>
          <Faculties locale={locale} faculties={university.faculties} />
        </main>
      </div>
    );
  }

  return (
    <CatalogSearchPage
      locale={locale}
      heading={`${t.catalog.universities}: ${university.name}`}
      subtitle={university.location?.name}
      basePath={`/${locale}/universities/${university.id}`}
      query={query}
      catalogs={catalogs}
      fixedInput={{ universityId: String(university.id) }}
      fixedParams={{ university_id: String(university.id) }}
    >
      <Faculties locale={locale} faculties={university.faculties} />
    </CatalogSearchPage>
  );
}

function Faculties({
  locale,
  faculties,
}: {
  locale: Locale;
  faculties: Array<{ id: number; name: string }>;
}) {
  if (faculties.length === 0) return null;
  const t = siteCopy(locale);

  return (
    <section aria-labelledby="faculties-heading" className="mt-6 max-w-3xl">
      <h2 id="faculties-heading" className="text-sm font-semibold text-slate-700">
        {t.catalog.faculties}
      </h2>
      <ul className="mt-2 flex flex-wrap gap-2">
        {faculties.map((faculty) => (
          <li
            key={faculty.id}
            className="rounded-full bg-white px-3 py-1.5 text-sm text-slate-700 ring-1 ring-slate-200"
          >
            {faculty.name}
          </li>
        ))}
      </ul>
    </section>
  );
}
