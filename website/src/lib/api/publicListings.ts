const apiBase = process.env.API_INTERNAL_URL || 'http://localhost:8000/api/v1';

export type PublicLocale = 'en' | 'ar';

export type Paginated<T> = {
  data: T[];
  meta: { current_page: number; per_page: number; total: number; last_page: number };
};

export type PublicImage = {
  url: string;
  alt_text: string | null;
  width: number | null;
  height: number | null;
};

export type PublicListing = {
  id: number;
  slug: string;
  title: string;
  description: string | null;
  price: { amount: string; currency: string };
  deposit: { amount: string; currency: string } | null;
  rental_period: string;
  available_from: string | null;
  available_until: string | null;
  published_at: string | null;
  rentable: { type: string; id: number; name: string | null; capacity: number | null };
  rentables_summary: { type: string; total: number; available: number } | null;
  amenities: CatalogItem[];
  owner: { display_name: string; verified: boolean } | null;
  property: {
    title: string;
    description: string | null;
    property_type: string | null;
    location: { id: number; name: string; slug: string; type?: string } | null;
    address_line: string | null;
    hide_exact_address: boolean;
    is_featured: boolean;
    cover_image: PublicImage | null;
    nearby_places: Array<{
      id?: number;
      name: string;
      category: string;
      distance_m?: number | null;
      walking_minutes?: number | null;
    }>;
  } | null;
  unit: {
    bedrooms: number | null;
    bathrooms: string | null;
    area_sqm: string | null;
    furnishing: string | null;
  } | null;
  created_at: string | null;
  review_summary: { average: number | null; count: number; distribution: Record<number, number> };
};

export type PublicReview = {
  id: number;
  rating: number;
  comment: string | null;
  author: { id: number; name: string } | null;
  created_at: string | null;
};

export type CatalogItem = { id: number; key: string; name: string };
export type Amenity = CatalogItem & { icon: string | null; category: string | null };
export type LocationItem = {
  id: number;
  type: string;
  name: string;
  slug: string;
  parent_id: number | null;
};
export type LocationDetail = LocationItem & { path: LocationItem[] };
export type UniversityItem = {
  id: number;
  name: string;
  slug: string;
  latitude: number | null;
  longitude: number | null;
  location: LocationItem | null;
  faculties: Array<{ id: number; name: string }>;
};

export function publicApiUrl(path: string) {
  return `${apiBase.replace(/\/$/, '')}${path.startsWith('/') ? path : `/${path}`}`;
}

/** Reads a public API endpoint; returns null for network errors, non-2xx responses or bad JSON. */
export async function fetchPublicJson<T>(path: string, locale: string): Promise<T | null> {
  try {
    const response = await fetch(publicApiUrl(path), {
      headers: { Accept: 'application/json', 'Accept-Language': locale },
      cache: 'no-store',
    });
    if (!response.ok) return null;
    return (await response.json()) as T;
  } catch {
    return null;
  }
}
