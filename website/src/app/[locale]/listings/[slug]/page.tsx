import Link from 'next/link';
import Image from 'next/image';
import { notFound } from 'next/navigation';
import { publicApiUrl } from '@/lib/api/publicListings';

type Listing = {
  title: string;
  description: string | null;
  price: { amount: string; currency: string };
  rental_period: string;
  available_from: string | null;
  rentable: { type: string; name: string | null; capacity: number | null };
  unit: { bedrooms: number | null; bathrooms: string | null; area_sqm: string | null; furnishing: string | null } | null;
  property: {
    title: string;
    description: string | null;
    property_type: string | null;
    location: { name: string } | null;
    address_line: string | null;
    cover_image: { url: string; alt_text: string | null; width: number | null; height: number | null } | null;
    nearby_places: Array<{ name: string; category: string }>;
  } | null;
};

const messages = {
  en: { back: 'Back to homes', unavailable: 'This home is unavailable.', home: 'Home', rent: 'Rent', available: 'Available from', bedrooms: 'Bedrooms', bathrooms: 'Bathrooms', area: 'Area', furnishing: 'Furnishing', nearby: 'Nearby places', noDescription: 'Contact the host to learn more about this home.' },
  ar: { back: 'العودة إلى المساكن', unavailable: 'هذا السكن غير متاح.', home: 'السكن', rent: 'الإيجار', available: 'متاح من', bedrooms: 'غرف النوم', bathrooms: 'الحمامات', area: 'المساحة', furnishing: 'التأثيث', nearby: 'أماكن قريبة', noDescription: 'تواصل مع المضيف لمعرفة المزيد عن هذا السكن.' },
} as const;

type ListingParams = Promise<{ locale: string; slug: string }>;

export async function generateMetadata({ params }: { params: ListingParams }) {
  const { locale, slug } = await params;
  if (locale !== 'en' && locale !== 'ar') notFound();
  try {
    const response = await fetch(publicApiUrl(`/listings/${encodeURIComponent(slug)}`), { headers: { Accept: 'application/json', 'Accept-Language': locale }, cache: 'no-store' });
    if (response.ok) {
      const body = (await response.json()) as { data: Listing };
      return { title: body.data.title };
    }
  } catch { /* The page handles API unavailability. */ }
  return { title: locale === 'ar' ? 'تفاصيل السكن' : 'Home details' };
}

export default async function ListingPage({ params }: { params: ListingParams }) {
  const { locale, slug } = await params;
  if (locale !== 'en' && locale !== 'ar') notFound();
  const t = messages[locale];
  let listing: Listing | null = null;
  let missing = false;
  try {
    const response = await fetch(publicApiUrl(`/listings/${encodeURIComponent(slug)}`), { headers: { Accept: 'application/json', 'Accept-Language': locale }, cache: 'no-store' });
    if (response.status === 404) missing = true;
    if (response.ok) listing = ((await response.json()) as { data: Listing }).data;
  } catch { /* Render the unavailable state if the API cannot be reached. */ }

  if (missing) notFound();
  if (!listing) return <main className="mx-auto max-w-3xl p-8"><Link href={`/${locale}`} className="text-emerald-800">← {t.back}</Link><p className="mt-10 rounded-xl bg-white p-6">{t.unavailable}</p></main>;
  const price = new Intl.NumberFormat(locale === 'ar' ? 'ar-EG' : 'en-EG').format(Number(listing.price.amount));

  return (
    <main className="min-h-screen bg-[#f7f8f5] px-5 py-6 text-slate-900 sm:px-8">
      <article className="mx-auto max-w-5xl">
        <Link href={`/${locale}`} className="font-medium text-emerald-900">← {t.back}</Link>
        {listing.property?.cover_image && <div className="relative mt-6 h-[300px] overflow-hidden rounded-3xl bg-slate-100 sm:h-[540px]"><Image src={listing.property.cover_image.url} alt={listing.property.cover_image.alt_text || listing.property.title} fill unoptimized sizes="(max-width: 640px) 100vw, 80vw" className="object-cover" /></div>}
        <div className="grid gap-8 py-8 md:grid-cols-[1fr_300px]">
          <div>
            <p className="text-sm text-emerald-800">{[listing.property?.property_type, listing.property?.location?.name].filter(Boolean).join(' · ')}</p>
            <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">{listing.title}</h1>
            <p className="mt-2 text-slate-600">{listing.property?.title}{listing.rentable.name ? ` · ${listing.rentable.name}` : ''}</p>
            <section className="mt-8 rounded-2xl bg-white p-6 ring-1 ring-slate-200">
              <h2 className="text-lg font-semibold">{t.home}</h2>
              <p className="mt-3 whitespace-pre-line leading-7 text-slate-600">{listing.description || listing.property?.description || t.noDescription}</p>
              <dl className="mt-6 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                {listing.unit?.bedrooms !== null && listing.unit?.bedrooms !== undefined && <div><dt className="text-slate-500">{t.bedrooms}</dt><dd className="mt-1 font-medium">{listing.unit.bedrooms}</dd></div>}
                {listing.unit?.bathrooms && <div><dt className="text-slate-500">{t.bathrooms}</dt><dd className="mt-1 font-medium">{listing.unit.bathrooms}</dd></div>}
                {listing.unit?.area_sqm && <div><dt className="text-slate-500">{t.area}</dt><dd className="mt-1 font-medium">{listing.unit.area_sqm} m²</dd></div>}
                {listing.unit?.furnishing && <div><dt className="text-slate-500">{t.furnishing}</dt><dd className="mt-1 font-medium">{listing.unit.furnishing}</dd></div>}
              </dl>
            </section>
            {!!listing.property?.nearby_places.length && <section className="mt-5 rounded-2xl bg-white p-6 ring-1 ring-slate-200"><h2 className="font-semibold">{t.nearby}</h2><ul className="mt-3 flex flex-wrap gap-2">{listing.property.nearby_places.map((place, i) => <li key={`${place.name}-${i}`} className="rounded-full bg-emerald-50 px-3 py-1.5 text-sm text-emerald-900">{place.name}</li>)}</ul></section>}
          </div>
          <aside className="h-fit rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <p className="text-sm text-slate-500">{t.rent}</p>
            <p className="mt-1 text-2xl font-semibold">{price} {listing.price.currency}</p>
            <p className="text-sm text-slate-500">/ {listing.rental_period}</p>
            {listing.available_from && <p className="mt-5 text-sm text-slate-600">{t.available}: {listing.available_from}</p>}
          </aside>
        </div>
      </article>
    </main>
  );
}
