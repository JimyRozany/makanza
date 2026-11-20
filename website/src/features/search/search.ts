export type SearchQuery = Record<string, string | string[] | undefined>;

export type ListingSearchInput = {
  q?: string;
  minPrice?: string;
  maxPrice?: string;
  rentalPeriod?: string;
  bedrooms?: string;
  propertyTypeId?: string;
  locationId?: string;
  universityId?: string;
  maxDistanceKm?: string;
  amenityIds?: string[];
  availableOn?: string;
  sort?: string;
  page?: number;
  perPage?: number;
};

export const sortOptions = ['newest', 'price_asc', 'price_desc', 'featured'] as const;
export type SortOption = (typeof sortOptions)[number];

export const defaultSort: SortOption = 'newest';
export const defaultDistanceKm = '5';
export const listingsPerPage = 12;

export function queryValue(query: SearchQuery, key: string): string {
  const value = query[key];
  if (Array.isArray(value)) return value[0] || '';
  return value || '';
}

export function queryValues(query: SearchQuery, key: string): string[] {
  const value = query[key];
  if (Array.isArray(value)) return value.filter(Boolean);
  return value ? [value] : [];
}

export function parsePage(value: string): number {
  const page = Number.parseInt(value, 10);
  return Number.isFinite(page) && page > 0 ? page : 1;
}

export function normalizeSort(value: string): SortOption {
  return (sortOptions as readonly string[]).includes(value) ? (value as SortOption) : defaultSort;
}

/** Maps public URL parameters (the ones the search form submits) to a listing query input. */
export function searchInputFromQuery(query: SearchQuery): ListingSearchInput {
  const universityId = queryValue(query, 'university_id');
  const requestedDistance = queryValue(query, 'max_distance_km');

  return {
    q: queryValue(query, 'q'),
    minPrice: queryValue(query, 'min_price'),
    maxPrice: queryValue(query, 'max_price'),
    rentalPeriod: queryValue(query, 'rental_period'),
    bedrooms: queryValue(query, 'bedrooms'),
    propertyTypeId: queryValue(query, 'property_type_id'),
    locationId: queryValue(query, 'location_id'),
    universityId,
    maxDistanceKm: universityId ? requestedDistance || defaultDistanceKm : '',
    amenityIds: queryValues(query, 'amenity_ids'),
    availableOn: queryValue(query, 'available_on'),
    sort: normalizeSort(queryValue(query, 'sort')),
    page: parsePage(queryValue(query, 'page')),
  };
}

/** Builds the `/listings` API query string. University and radius are always sent together. */
export function buildListingQuery(input: ListingSearchInput): URLSearchParams {
  const params = new URLSearchParams();
  params.set('sort', normalizeSort(input.sort ?? defaultSort));
  params.set('page', String(Math.max(1, input.page ?? 1)));
  params.set('per_page', String(Math.max(1, Math.min(50, input.perPage ?? listingsPerPage))));

  if (input.q) params.set('filter[q]', input.q);
  if (input.minPrice) params.set('filter[min_price]', input.minPrice);
  if (input.maxPrice) params.set('filter[max_price]', input.maxPrice);
  if (input.rentalPeriod) params.set('filter[rental_period]', input.rentalPeriod);
  if (input.bedrooms) params.set('filter[bedrooms]', input.bedrooms);
  if (input.propertyTypeId) params.set('filter[property_type_id]', input.propertyTypeId);
  if (input.locationId) params.set('filter[location_id]', input.locationId);
  if (input.availableOn) params.set('filter[available_on]', input.availableOn);
  for (const amenityId of input.amenityIds ?? []) {
    if (amenityId) params.append('filter[amenity_ids][]', amenityId);
  }
  if (input.universityId) {
    params.set('filter[university_id]', input.universityId);
    params.set('filter[max_distance_km]', input.maxDistanceKm || defaultDistanceKm);
  }

  return params;
}

/** Rebuilds a site URL (search page or a catalog page) with the given overrides. */
export function queryHref(
  basePath: string,
  query: SearchQuery,
  overrides: Record<string, string | string[] | undefined> = {},
): string {
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries({ ...query, ...overrides })) {
    if (Array.isArray(value)) {
      for (const item of value) if (item) params.append(key, item);
    } else if (value) {
      params.set(key, value);
    }
  }
  const search = params.toString();
  return search ? `${basePath}?${search}` : basePath;
}
