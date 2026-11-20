import { describe, expect, it } from 'vitest';
import {
  buildListingQuery,
  normalizeSort,
  parsePage,
  queryHref,
  queryValue,
  queryValues,
  searchInputFromQuery,
} from '@/features/search/search';
import { alternatesFor } from '@/lib/site';
import { rentalPeriodLabel } from '@/lib/i18n';

describe('search query parsing', () => {
  it('reads single and repeated values', () => {
    expect(queryValue({ q: 'maadi' }, 'q')).toBe('maadi');
    expect(queryValue({ q: ['first', 'second'] }, 'q')).toBe('first');
    expect(queryValue({ page: undefined }, 'page')).toBe('');
    expect(queryValues({ amenity_ids: ['1', '2'] }, 'amenity_ids')).toEqual(['1', '2']);
    expect(queryValues({ amenity_ids: '3' }, 'amenity_ids')).toEqual(['3']);
    expect(queryValues({}, 'amenity_ids')).toEqual([]);
  });

  it('parses pages and whitelists sorting', () => {
    expect(parsePage('3')).toBe(3);
    expect(parsePage('0')).toBe(1);
    expect(parsePage('abc')).toBe(1);
    expect(normalizeSort('price_asc')).toBe('price_asc');
    expect(normalizeSort('drop table')).toBe('newest');
  });

  it('pairs the university with a default radius', () => {
    const input = searchInputFromQuery({ university_id: '7' });
    expect(input.universityId).toBe('7');
    expect(input.maxDistanceKm).toBe('5');

    const query = buildListingQuery(input);
    expect(query.get('filter[university_id]')).toBe('7');
    expect(query.get('filter[max_distance_km]')).toBe('5');
  });

  it('drops the radius when no university is selected', () => {
    const query = buildListingQuery({ maxDistanceKm: '10' });
    expect(query.has('filter[university_id]')).toBe(false);
    expect(query.has('filter[max_distance_km]')).toBe(false);
  });
});

describe('listing query building', () => {
  it('applies defaults and every supported filter', () => {
    const query = buildListingQuery({
      q: 'studio',
      minPrice: '1000',
      maxPrice: '5000',
      rentalPeriod: 'monthly',
      bedrooms: '2',
      propertyTypeId: '4',
      locationId: '9',
      availableOn: '2026-12-01',
      amenityIds: ['1', '2'],
      page: 2,
    });

    expect(query.get('sort')).toBe('newest');
    expect(query.get('page')).toBe('2');
    expect(query.get('per_page')).toBe('12');
    expect(query.get('filter[q]')).toBe('studio');
    expect(query.get('filter[min_price]')).toBe('1000');
    expect(query.get('filter[max_price]')).toBe('5000');
    expect(query.get('filter[rental_period]')).toBe('monthly');
    expect(query.get('filter[bedrooms]')).toBe('2');
    expect(query.get('filter[property_type_id]')).toBe('4');
    expect(query.get('filter[location_id]')).toBe('9');
    expect(query.get('filter[available_on]')).toBe('2026-12-01');
    expect(query.getAll('filter[amenity_ids][]')).toEqual(['1', '2']);
  });

  it('clamps paging and per_page', () => {
    const query = buildListingQuery({ page: -1, perPage: 500 });
    expect(query.get('page')).toBe('1');
    expect(query.get('per_page')).toBe('50');
  });
});

describe('queryHref', () => {
  it('rebuilds a URL with repeated values and overrides', () => {
    const href = queryHref('/en', { amenity_ids: ['1', '2'], q: 'room', page: '1' }, { page: '3' });
    expect(href).toBe('/en?amenity_ids=1&amenity_ids=2&q=room&page=3');
  });

  it('returns the base path when there are no parameters', () => {
    expect(queryHref('/ar/cities/5', {})).toBe('/ar/cities/5');
  });
});

describe('metadata helpers', () => {
  it('points canonical and language alternates at the same localized path', () => {
    expect(alternatesFor('ar', '/listings/home')).toEqual({
      canonical: '/ar/listings/home',
      languages: {
        en: '/en/listings/home',
        ar: '/ar/listings/home',
        'x-default': '/en/listings/home',
      },
    });
  });

  it('formats rental periods per locale', () => {
    expect(rentalPeriodLabel('monthly', 'en')).toBe('month');
    expect(rentalPeriodLabel('monthly', 'ar')).toBe('شهر');
    expect(rentalPeriodLabel('unknown', 'en')).toBe('unknown');
  });
});
