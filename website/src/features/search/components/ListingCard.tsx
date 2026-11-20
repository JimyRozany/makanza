import Image from 'next/image';
import Link from 'next/link';
import type { PublicListing } from '@/lib/api/publicListings';
import type { Locale } from '@/lib/i18n';
import { formatPrice, rentalPeriodLabel, siteCopy } from '@/lib/i18n';

export function ListingCard({ listing, locale }: { listing: PublicListing; locale: Locale }) {
  const t = siteCopy(locale);
  const property = listing.property;
  const periodLabel = rentalPeriodLabel(listing.rental_period, locale);
  const locationName = property?.location?.name;
  const summary = listing.rentables_summary;
  const summaryLabel =
    summary?.type === 'bed'
      ? `${summary.available}/${summary.total} ${t.listing.bedsSummary.toLowerCase()}`
      : summary?.type === 'room'
        ? `${summary.available}/${summary.total} ${t.listing.roomsSummary.toLowerCase()}`
        : null;

  return (
    <article className="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 transition hover:shadow-md">
      <div className="relative aspect-[4/3] bg-slate-100">
        {property?.cover_image ? (
          <Image
            src={property.cover_image.url}
            alt={property.cover_image.alt_text || property.title}
            fill
            unoptimized
            sizes="(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 33vw"
            className="object-cover"
          />
        ) : (
          <div
            aria-hidden
            className="flex h-full items-center justify-center text-sm text-slate-400"
          >
            {t.brand}
          </div>
        )}
        {property?.is_featured && (
          <span className="absolute start-3 top-3 rounded-full bg-emerald-900 px-3 py-1 text-xs font-semibold text-white">
            {t.card.featured}
          </span>
        )}
      </div>
      <div className="p-5">
        <p className="text-sm text-emerald-800">
          {[property?.property_type, locationName].filter(Boolean).join(' · ')}
        </p>
        <h3 className="mt-2 line-clamp-2 text-lg font-semibold">
          <Link
            href={`/${locale}/listings/${listing.slug}`}
            className="hover:text-emerald-900 focus:outline-none focus-visible:underline"
          >
            {listing.title}
          </Link>
        </h3>
        <p className="mt-1 text-sm text-slate-500">{property?.title}</p>
        {summaryLabel && <p className="mt-2 text-sm text-slate-600">{summaryLabel}</p>}
        {listing.available_from && (
          <p className="mt-1 text-xs text-slate-500">
            {t.card.availableFrom} {listing.available_from}
          </p>
        )}
        <div className="mt-5 flex items-end justify-between gap-3">
          <p className="font-semibold">
            {formatPrice(listing.price.amount, locale)}{' '}
            <span className="text-sm">{listing.price.currency}</span>
            <span className="block text-xs font-normal text-slate-500">
              {t.card.per} {periodLabel}
            </span>
          </p>
          <Link
            href={`/${locale}/listings/${listing.slug}`}
            className="rounded-full border border-emerald-900 px-4 py-2 text-sm font-medium text-emerald-900 hover:bg-emerald-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2"
          >
            {t.home.details}
          </Link>
        </div>
      </div>
    </article>
  );
}
