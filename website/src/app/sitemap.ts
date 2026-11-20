import type { MetadataRoute } from 'next';
import {
  fetchPublicJson,
  type CatalogItem,
  type LocationItem,
  type Paginated,
  type PublicListing,
  type UniversityItem,
} from '@/lib/api/publicListings';
import { absoluteUrl } from '@/lib/site';

const staticPaths = [
  '',
  '/cities',
  '/universities',
  '/categories',
  '/about',
  '/contact',
  '/faq',
  '/privacy',
  '/terms',
];

function localized(urlPath: string, lastModified?: string): MetadataRoute.Sitemap[number] {
  return {
    url: absoluteUrl(`/en${urlPath}`),
    lastModified: lastModified ? new Date(lastModified) : undefined,
    changeFrequency: 'weekly',
    priority: urlPath === '' ? 1 : 0.6,
    alternates: {
      languages: {
        en: absoluteUrl(`/en${urlPath}`),
        ar: absoluteUrl(`/ar${urlPath}`),
        'x-default': absoluteUrl(`/en${urlPath}`),
      },
    },
  };
}

async function allListings(): Promise<PublicListing[]> {
  const listings: PublicListing[] = [];
  for (let page = 1; page <= 20; page += 1) {
    const body = await fetchPublicJson<Paginated<PublicListing>>(
      `/listings?per_page=50&page=${page}&sort=newest`,
      'en',
    );
    if (!body) break;
    listings.push(...body.data);
    if (body.meta.current_page >= body.meta.last_page) break;
  }
  return listings;
}

export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const [listings, cities, universities, categories] = await Promise.all([
    allListings(),
    fetchPublicJson<Paginated<LocationItem>>('/locations?filter[type]=city&per_page=200', 'en'),
    fetchPublicJson<Paginated<UniversityItem>>('/universities?per_page=200', 'en'),
    fetchPublicJson<Paginated<CatalogItem>>('/property-types?per_page=200', 'en'),
  ]);

  return [
    ...staticPaths.map((path) => localized(path)),
    ...(cities?.data ?? []).map((city) => localized(`/cities/${city.id}`)),
    ...(universities?.data ?? [])
      .filter((university) => university.latitude !== null && university.longitude !== null)
      .map((university) => localized(`/universities/${university.id}`)),
    ...(categories?.data ?? []).map((category) =>
      localized(`/categories/${encodeURIComponent(category.key)}`),
    ),
    ...listings.map((listing) =>
      localized(`/listings/${listing.slug}`, listing.published_at ?? undefined),
    ),
  ];
}
