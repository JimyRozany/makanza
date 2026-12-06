import { BookingActions } from '@/features/dashboard/BookingActions';
import type { Metadata } from 'next';
import Image from 'next/image';
import Link from 'next/link';
import { notFound } from 'next/navigation';
import { SiteFooter } from '@/components/site/SiteFooter';
import { SiteHeader, SkipLink } from '@/components/site/SiteHeader';
import { fetchPublicJson, publicApiUrl, type Paginated, type PublicListing, type PublicReview } from '@/lib/api/publicListings';
import { formatPrice, isLocale, rentalPeriodLabel, siteCopy } from '@/lib/i18n';
import { absoluteUrl, alternatesFor, siteName } from '@/lib/site';

export const instant = false;

type ListingParams = Promise<{ locale: string; slug: string }>;

export async function generateMetadata({ params }: { params: ListingParams }): Promise<Metadata> {
  const { locale, slug } = await params;
  if (!isLocale(locale)) notFound();
  const { listing } = await loadListing(locale, slug);
  if (!listing) {
    return {
      title: locale === 'ar' ? 'تفاصيل السكن' : 'Home details',
      alternates: alternatesFor(locale, `/listings/${slug}`),
    };
  }

  const description =
    listing.description ?? listing.property?.description ?? siteCopy(locale).listing.noDescription;
  const image = listing.property?.cover_image?.url;

  return {
    title: listing.title,
    description: description.slice(0, 160),
    alternates: alternatesFor(locale, `/listings/${listing.slug}`),
    openGraph: {
      title: listing.title,
      description: description.slice(0, 160),
      type: 'article',
      siteName: siteName(locale),
      url: absoluteUrl(`/${locale}/listings/${listing.slug}`),
      images: image
        ? [{ url: image, alt: listing.property?.cover_image?.alt_text ?? listing.title }]
        : undefined,
    },
  };
}

async function loadListing(
  locale: string,
  slug: string,
): Promise<{ listing: PublicListing | null; missing: boolean; reviews: PublicReview[] }> {
  try {
    const response = await fetch(publicApiUrl(`/listings/${encodeURIComponent(slug)}`), {
      headers: { Accept: 'application/json', 'Accept-Language': locale },
      cache: 'no-store',
    });
    if (response.status === 404) return { listing: null, missing: true, reviews: [] };
    if (!response.ok) return { listing: null, missing: false, reviews: [] };
    const body = (await response.json()) as { data: PublicListing };
    const reviewPage = await fetchPublicJson<Paginated<PublicReview>>(`/listings/${encodeURIComponent(slug)}/reviews`, locale);
    return { listing: body.data, missing: false, reviews: reviewPage?.data ?? [] };
  } catch {
    return { listing: null, missing: false, reviews: [] };
  }
}

export default async function ListingPage({ params }: { params: ListingParams }) {
  const { locale, slug } = await params;
  if (!isLocale(locale)) notFound();
  const t = siteCopy(locale);
  const { listing, missing, reviews } = await loadListing(locale, slug);

  if (missing) notFound();

  if (!listing) {
    return (
      <div className="min-h-screen bg-[#f7f8f5] text-slate-900">
        <SkipLink locale={locale} />
        <SiteHeader locale={locale} pathAfterLocale={`/listings/${slug}`} />
        <main id="main" className="mx-auto max-w-3xl px-5 py-10 sm:px-8">
          <Link href={`/${locale}`} className="font-medium text-emerald-900">
            ← {t.listing.back}
          </Link>
          <p className="mt-10 rounded-xl bg-white p-6 ring-1 ring-slate-200">
            {t.listing.unavailable}
          </p>
        </main>
        <SiteFooter locale={locale} />
      </div>
    );
  }

  const property = listing.property;
  const periodLabel = rentalPeriodLabel(listing.rental_period, locale);
  const summary = listing.rentables_summary;
  const jsonLd = {
    '@context': 'https://schema.org',
    '@type': 'Product',
    name: listing.title,
    description: listing.description ?? property?.description ?? undefined,
    image: property?.cover_image?.url ? [property.cover_image.url] : undefined,
    url: absoluteUrl(`/${locale}/listings/${listing.slug}`),
    category: property?.property_type ?? undefined,
    offers: {
      '@type': 'Offer',
      price: listing.price.amount,
      priceCurrency: listing.price.currency,
      url: absoluteUrl(`/${locale}/listings/${listing.slug}`),
    },
  };

  return (
    <div className="min-h-screen bg-[#f7f8f5] text-slate-900">
      <SkipLink locale={locale} />
      <SiteHeader locale={locale} pathAfterLocale={`/listings/${listing.slug}`} />
      <main id="main" className="mx-auto max-w-5xl px-5 pb-14 sm:px-8">
        <article>
          <Link
            href={`/${locale}`}
            className="font-medium text-emerald-900 focus:outline-none focus-visible:underline"
          >
            ← {t.listing.back}
          </Link>

          {property?.cover_image && (
            <div className="relative mt-6 h-[300px] overflow-hidden rounded-3xl bg-slate-100 sm:h-[520px]">
              <Image
                src={property.cover_image.url}
                alt={property.cover_image.alt_text || property.title}
                fill
                unoptimized
                priority
                sizes="(max-width: 640px) 100vw, 80vw"
                className="object-cover"
              />
            </div>
          )}

          <div className="grid gap-8 py-8 md:grid-cols-[1fr_320px]">
            <div>
              <p className="text-sm text-emerald-800">
                {[property?.property_type, property?.location?.name].filter(Boolean).join(' · ')}
              </p>
              <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                {listing.title}
              </h1>
              <p className="mt-2 text-slate-600">
                {property?.title}
                {listing.rentable.name ? ` · ${listing.rentable.name}` : ''}
              </p>

              <BookingActions listingId={listing.id} />
              <section
                aria-labelledby="home-heading"
                className="mt-8 rounded-2xl bg-white p-6 ring-1 ring-slate-200"
              >
                <h2 id="home-heading" className="text-lg font-semibold">
                  {t.listing.home}
                </h2>
                <p className="mt-3 whitespace-pre-line leading-7 text-slate-600">
                  {listing.description || property?.description || t.listing.noDescription}
                </p>
                <dl className="mt-6 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                  {listing.unit?.bedrooms !== null && listing.unit?.bedrooms !== undefined && (
                    <div>
                      <dt className="text-slate-500">{t.listing.bedrooms}</dt>
                      <dd className="mt-1 font-medium">{listing.unit.bedrooms}</dd>
                    </div>
                  )}
                  {listing.unit?.bathrooms && (
                    <div>
                      <dt className="text-slate-500">{t.listing.bathrooms}</dt>
                      <dd className="mt-1 font-medium">{listing.unit.bathrooms}</dd>
                    </div>
                  )}
                  {listing.unit?.area_sqm && (
                    <div>
                      <dt className="text-slate-500">{t.listing.area}</dt>
                      <dd className="mt-1 font-medium">{listing.unit.area_sqm} m²</dd>
                    </div>
                  )}
                  {listing.unit?.furnishing && (
                    <div>
                      <dt className="text-slate-500">{t.listing.furnishing}</dt>
                      <dd className="mt-1 font-medium">{listing.unit.furnishing}</dd>
                    </div>
                  )}
                </dl>
                {summary && (
                  <p className="mt-5 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                    {summary.type === 'bed' ? t.listing.bedsSummary : t.listing.roomsSummary}:{' '}
                    {summary.available} {t.listing.availableOf} {summary.total}
                  </p>
                )}
              </section>

              {listing.amenities.length > 0 && (
                <section
                  aria-labelledby="amenities-heading"
                  className="mt-5 rounded-2xl bg-white p-6 ring-1 ring-slate-200"
                >
                  <h2 id="amenities-heading" className="font-semibold">
                    {t.listing.amenities}
                  </h2>
                  <ul className="mt-3 flex flex-wrap gap-2">
                    {listing.amenities.map((amenity) => (
                      <li
                        key={amenity.id}
                        className="rounded-full bg-slate-100 px-3 py-1.5 text-sm text-slate-700"
                      >
                        {amenity.name}
                      </li>
                    ))}
                  </ul>
                </section>
              )}

              <section
                aria-labelledby="reviews-heading"
                className="mt-5 rounded-2xl bg-white p-6 ring-1 ring-slate-200"
              >
                <div className="flex items-center justify-between gap-3">
                  <h2 id="reviews-heading" className="font-semibold">{t.listing.reviews}</h2>
                  <p className="text-sm text-slate-600">
                    {listing.review_summary.average === null
                      ? `${t.listing.noReviews}`
                      : `${t.listing.rating}: ${listing.review_summary.average} / 5 (${listing.review_summary.count})`}
                  </p>
                </div>
                {reviews.length === 0 ? (
                  <p className="mt-3 text-sm text-slate-600">{t.listing.noReviews}</p>
                ) : (
                  <ul className="mt-4 space-y-3">
                    {reviews.map((review) => (
                      <li key={review.id} className="rounded-lg bg-slate-50 p-4">
                        <p className="text-sm font-medium">{review.author?.name ?? '—'} · {review.rating}/5</p>
                        {review.comment && <p className="mt-2 whitespace-pre-line text-sm text-slate-600">{review.comment}</p>}
                      </li>
                    ))}
                  </ul>
                )}
              </section>

              {!!property?.nearby_places.length && (
                <section
                  aria-labelledby="nearby-heading"
                  className="mt-5 rounded-2xl bg-white p-6 ring-1 ring-slate-200"
                >
                  <h2 id="nearby-heading" className="font-semibold">
                    {t.listing.nearby}
                  </h2>
                  <ul className="mt-3 flex flex-wrap gap-2">
                    {property.nearby_places.map((place, index) => (
                      <li
                        key={`${place.name}-${index}`}
                        className="rounded-full bg-emerald-50 px-3 py-1.5 text-sm text-emerald-900"
                      >
                        {place.name}
                      </li>
                    ))}
                  </ul>
                </section>
              )}

              {listing.owner && (
                <section
                  aria-labelledby="owner-heading"
                  className="mt-5 rounded-2xl bg-white p-6 ring-1 ring-slate-200"
                >
                  <h2 id="owner-heading" className="font-semibold">
                    {t.listing.owner}
                  </h2>
                  <p className="mt-2 text-slate-700">{listing.owner.display_name}</p>
                  {listing.owner.verified && (
                    <p className="mt-1 inline-block rounded-full bg-emerald-900 px-3 py-1 text-xs font-semibold text-white">
                      {t.listing.verifiedOwner}
                    </p>
                  )}
                </section>
              )}
            </div>

            <aside className="h-fit rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
              <p className="text-sm text-slate-500">{t.listing.rent}</p>
              <p className="mt-1 text-2xl font-semibold">
                {formatPrice(listing.price.amount, locale)} {listing.price.currency}
              </p>
              <p className="text-sm text-slate-500">/ {periodLabel}</p>
              {listing.deposit && (
                <p className="mt-4 text-sm text-slate-600">
                  {t.listing.deposit}: {formatPrice(listing.deposit.amount, locale)}{' '}
                  {listing.deposit.currency}
                </p>
              )}
              {listing.available_from && (
                <p className="mt-5 text-sm text-slate-600">
                  {t.listing.availableFrom}:{' '}
                  <time dateTime={listing.available_from}>{listing.available_from}</time>
                </p>
              )}
              {listing.available_until && (
                <p className="mt-1 text-sm text-slate-600">
                  {t.listing.availableUntil}:{' '}
                  <time dateTime={listing.available_until}>{listing.available_until}</time>
                </p>
              )}
            </aside>
          </div>
        </article>
      </main>
      <SiteFooter locale={locale} />
      <script
        type="application/ld+json"
        dangerouslySetInnerHTML={{ __html: JSON.stringify(jsonLd).replace(/</g, '\\u003c') }}
      />
    </div>
  );
}
