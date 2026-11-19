import Link from 'next/link';
import Image from 'next/image';
import { notFound } from 'next/navigation';
import { publicApiUrl } from '@/lib/api/publicListings';

type Listing = {
  id: number;
  slug: string;
  title: string;
  price: { amount: string; currency: string };
  rental_period: string;
  property: {
    title: string;
    property_type: string | null;
    location: { name: string } | null;
    cover_image: { url: string; alt_text: string | null; width: number | null; height: number | null } | null;
  } | null;
  unit: { bedrooms: number | null; bathrooms: string | null } | null;
};

type ListingResponse = { data: Listing[]; meta: { total: number; current_page: number; last_page: number } };
type PropertyType = { id: number; key: string; name: string };
type SearchParams = Promise<Record<string, string | string[] | undefined>>;

const copy = {
  en: {
    brand: 'Makanza', eyebrow: 'Student homes, made easier', title: 'Find a place to feel at home.',
    subtitle: 'Explore student-friendly homes near your campus.', search: 'Search by area or keyword',
    searchButton: 'Search homes', latest: 'Homes for students', results: 'available homes',
    empty: 'No homes match these filters yet.', unavailable: 'Listings are temporarily unavailable.',
    per: 'per', bedrooms: 'beds', baths: 'baths', details: 'View home', signIn: 'Sign in', listHome: 'List a home',
    minPrice: 'Min price', maxPrice: 'Max price', period: 'Rental period', any: 'Any', monthlyFilter: 'Monthly', weeklyFilter: 'Weekly', bedroomsFilter: 'Minimum bedrooms', category: 'Category',
    monthly: 'month', weekly: 'week', daily: 'day', yearly: 'year',
  },
  ar: {
    brand: 'مكانزة', eyebrow: 'سكن الطلاب أصبح أسهل', title: 'اعثر على مكان يشبه بيتك.',
    subtitle: 'اكتشف مساكن مناسبة للطلاب بالقرب من جامعتك.', search: 'ابحث بالمنطقة أو بكلمة',
    searchButton: 'ابحث عن سكن', latest: 'مساكن للطلاب', results: 'سكن متاح',
    empty: 'لا توجد مساكن تطابق خيارات البحث حالياً.', unavailable: 'الإعلانات غير متاحة مؤقتاً.',
    per: 'لكل', bedrooms: 'غرف', baths: 'حمامات', details: 'عرض السكن', signIn: 'تسجيل الدخول', listHome: 'أضف سكناً',
    minPrice: 'أقل سعر', maxPrice: 'أعلى سعر', period: 'مدة الإيجار', any: 'الكل', monthlyFilter: 'شهري', weeklyFilter: 'أسبوعي', bedroomsFilter: 'الحد الأدنى لغرف النوم', category: 'الفئة',
    monthly: 'شهر', weekly: 'أسبوع', daily: 'يوم', yearly: 'سنة',
  },
} as const;

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (locale !== 'en' && locale !== 'ar') notFound();
  return { title: locale === 'ar' ? 'سكن الطلاب | مكانزة' : 'Student homes | Makanza' };
}

export default async function HomePage({
  params,
  searchParams,
}: { params: Promise<{ locale: string }>; searchParams: SearchParams }) {
  const [{ locale }, query] = await Promise.all([params, searchParams]);
  if (locale !== 'en' && locale !== 'ar') notFound();
  const t = copy[locale];
  const termValue = query.q;
  const term = Array.isArray(termValue) ? termValue[0] : termValue || '';
  const queryValue = (key: string) => {
    const value = query[key];
    return Array.isArray(value) ? value[0] || '' : value || '';
  };
  const endpoint = new URL(publicApiUrl('/listings'));
  endpoint.searchParams.set('sort', 'newest');
  endpoint.searchParams.set('per_page', '12');
  if (term) endpoint.searchParams.set('filter[q]', term);
  for (const [key, param] of [['min_price', 'min_price'], ['max_price', 'max_price'], ['rental_period', 'rental_period'], ['bedrooms', 'bedrooms'], ['property_type_id', 'property_type_id']] as const) {
    const value = queryValue(param);
    if (value) endpoint.searchParams.set(`filter[${key}]`, value);
  }

  let propertyTypes: PropertyType[] = [];
  let result: ListingResponse | null = null;
  try {
    const [response, typeResponse] = await Promise.all([
      fetch(endpoint, { headers: { Accept: 'application/json', 'Accept-Language': locale }, cache: 'no-store' }),
      fetch(publicApiUrl('/property-types?per_page=200'), { headers: { Accept: 'application/json', 'Accept-Language': locale }, cache: 'no-store' }),
    ]);
    if (response.ok) result = (await response.json()) as ListingResponse;
    if (typeResponse.ok) propertyTypes = ((await typeResponse.json()) as { data: PropertyType[] }).data;
  } catch {
    result = null;
  }

  return (
    <main className="min-h-screen bg-[#f7f8f5] text-slate-900">
      <header className="mx-auto flex max-w-7xl items-center justify-between px-5 py-5 sm:px-8">
        <Link href={`/${locale}`} className="text-2xl font-bold tracking-tight text-emerald-900">{t.brand}</Link>
        <nav className="flex items-center gap-3 text-sm font-medium sm:gap-6">
          <Link href="/login" className="text-slate-700 hover:text-emerald-800">{t.signIn}</Link>
          <Link href="/register" className="rounded-full bg-emerald-900 px-4 py-2.5 text-white hover:bg-emerald-800">{t.listHome}</Link>
          <Link href={`/${locale === 'ar' ? 'en' : 'ar'}`} lang={locale === 'ar' ? 'en' : 'ar'} className="rounded-full border border-slate-300 px-3 py-2">{locale === 'ar' ? 'EN' : 'عربي'}</Link>
        </nav>
      </header>

      <section className="mx-auto max-w-7xl px-5 pb-14 pt-10 sm:px-8 sm:pt-16">
        <div className="max-w-3xl">
          <p className="mb-4 text-sm font-semibold uppercase tracking-[0.18em] text-emerald-800">{t.eyebrow}</p>
          <h1 className="text-4xl font-semibold leading-tight tracking-tight sm:text-6xl">{t.title}</h1>
          <p className="mt-5 max-w-2xl text-lg leading-8 text-slate-600">{t.subtitle}</p>
          <form action={`/${locale}`} className="mt-8 max-w-4xl rounded-2xl bg-white p-3 shadow-sm ring-1 ring-slate-200">
            <div className="flex flex-col gap-3 sm:flex-row">
              <input name="q" defaultValue={term} placeholder={t.search} aria-label={t.search} className="min-w-0 flex-1 rounded-xl px-4 py-3 outline-none placeholder:text-slate-400 focus:ring-2 focus:ring-emerald-700" />
              <button className="rounded-xl bg-emerald-900 px-6 py-3 font-semibold text-white hover:bg-emerald-800">{t.searchButton}</button>
            </div>
            <div className="mt-3 grid gap-2 sm:grid-cols-5">
              <input name="min_price" type="number" min="0" defaultValue={queryValue('min_price')} placeholder={t.minPrice} aria-label={t.minPrice} className="rounded-lg border border-slate-200 px-3 py-2 text-sm" />
              <input name="max_price" type="number" min="0" defaultValue={queryValue('max_price')} placeholder={t.maxPrice} aria-label={t.maxPrice} className="rounded-lg border border-slate-200 px-3 py-2 text-sm" />
              <select name="rental_period" defaultValue={queryValue('rental_period')} aria-label={t.period} className="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                <option value="">{t.period}: {t.any}</option><option value="monthly">{t.monthlyFilter}</option><option value="weekly">{t.weeklyFilter}</option><option value="daily">{t.daily}</option><option value="yearly">{t.yearly}</option>
              </select>
              <input name="bedrooms" type="number" min="0" defaultValue={queryValue('bedrooms')} placeholder={t.bedroomsFilter} aria-label={t.bedroomsFilter} className="rounded-lg border border-slate-200 px-3 py-2 text-sm" />
              <select name="property_type_id" defaultValue={queryValue('property_type_id')} aria-label={t.category} className="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                <option value="">{t.category}: {t.any}</option>{propertyTypes.map((type) => <option key={type.id} value={type.id}>{type.name}</option>)}
              </select>
            </div>
          </form>
        </div>
      </section>

      <section className="mx-auto max-w-7xl px-5 pb-20 sm:px-8">
        <div className="mb-6 flex items-end justify-between gap-4">
          <div>
            <h2 className="text-2xl font-semibold tracking-tight">{t.latest}</h2>
            <p className="mt-1 text-sm text-slate-500">{result ? `${result.meta.total} ${t.results}` : t.unavailable}</p>
          </div>
        </div>
        {result?.data.length ? (
          <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            {result.data.map((listing) => (
              <article key={listing.id} className="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                <div className="relative aspect-[4/3] bg-slate-100">
                  {listing.property?.cover_image ? <Image src={listing.property.cover_image.url} alt={listing.property.cover_image.alt_text || listing.property.title} fill unoptimized sizes="(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 33vw" className="object-cover" /> : null}
                </div>
                <div className="p-5">
                  <p className="text-sm text-emerald-800">{[listing.property?.property_type, listing.property?.location?.name].filter(Boolean).join(' · ')}</p>
                  <h3 className="mt-2 line-clamp-2 text-lg font-semibold">{listing.title}</h3>
                  <p className="mt-1 text-sm text-slate-500">{listing.property?.title}</p>
                  <div className="mt-5 flex items-end justify-between gap-3">
                    <p className="font-semibold">{new Intl.NumberFormat(locale === 'ar' ? 'ar-EG' : 'en-EG').format(Number(listing.price.amount))} <span className="text-sm">{listing.price.currency}</span><span className="block text-xs font-normal text-slate-500">{t.per} {t[listing.rental_period as keyof typeof t] || listing.rental_period}</span></p>
                    <Link href={`/${locale}/listings/${listing.slug}`} className="rounded-full border border-emerald-900 px-4 py-2 text-sm font-medium text-emerald-900 hover:bg-emerald-50">{t.details}</Link>
                  </div>
                </div>
              </article>
            ))}
          </div>
        ) : <p className="rounded-2xl bg-white p-8 text-slate-600 ring-1 ring-slate-200">{result ? t.empty : t.unavailable}</p>}
      </section>
    </main>
  );
}
