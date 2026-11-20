import {
  fetchPublicJson,
  type Amenity,
  type CatalogItem,
  type LocationItem,
  type Paginated,
  type PublicListing,
  type UniversityItem,
} from '@/lib/api/publicListings';
import type { Locale } from '@/lib/i18n';
import { buildListingQuery, type ListingSearchInput } from '@/features/search/search';

export type CatalogData = {
  propertyTypes: CatalogItem[];
  locations: LocationItem[];
  universities: UniversityItem[];
  amenities: Amenity[];
};

const emptyCatalogs: CatalogData = {
  propertyTypes: [],
  locations: [],
  universities: [],
  amenities: [],
};

export async function loadCatalogs(locale: Locale): Promise<CatalogData> {
  const [types, locations, universities, amenities] = await Promise.all([
    fetchPublicJson<Paginated<CatalogItem>>('/property-types?per_page=200', locale),
    fetchPublicJson<Paginated<LocationItem>>('/locations?filter[type]=city&per_page=200', locale),
    fetchPublicJson<Paginated<UniversityItem>>('/universities?per_page=200', locale),
    fetchPublicJson<Paginated<Amenity>>('/amenities?per_page=200', locale),
  ]);

  return {
    propertyTypes: types?.data ?? emptyCatalogs.propertyTypes,
    locations: locations?.data ?? emptyCatalogs.locations,
    universities: (universities?.data ?? []).filter(
      (university) => university.latitude !== null && university.longitude !== null,
    ),
    amenities: amenities?.data ?? emptyCatalogs.amenities,
  };
}

export async function searchListings(
  locale: Locale,
  input: ListingSearchInput,
): Promise<Paginated<PublicListing> | null> {
  const params = buildListingQuery(input);
  return fetchPublicJson<Paginated<PublicListing>>(`/listings?${params.toString()}`, locale);
}
