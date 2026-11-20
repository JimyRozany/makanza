import Link from 'next/link';
import type { Amenity, CatalogItem, LocationItem, UniversityItem } from '@/lib/api/publicListings';
import type { Locale } from '@/lib/i18n';
import { siteCopy } from '@/lib/i18n';
import { queryValue, queryValues, type SearchQuery } from '@/features/search/search';
import { UniversityRadiusFilter } from '@/features/search/components/UniversityRadiusFilter';

export function SearchFilters({
  locale,
  actionPath,
  query,
  catalogs,
  fixed = {},
}: {
  locale: Locale;
  actionPath: string;
  query: SearchQuery;
  catalogs: {
    propertyTypes: CatalogItem[];
    locations: LocationItem[];
    universities: UniversityItem[];
    amenities: Amenity[];
  };
  fixed?: Record<string, string>;
}) {
  const t = siteCopy(locale);
  const isFixed = (name: string) => Object.hasOwn(fixed, name);
  const selectedAmenities = queryValues(query, 'amenity_ids');
  const controlClass =
    'rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700';
  const labelClass = 'text-xs font-medium text-slate-600';

  return (
    <form
      action={actionPath}
      className="mt-8 max-w-5xl rounded-2xl bg-white p-3 shadow-sm ring-1 ring-slate-200"
    >
      {Object.entries(fixed).map(([name, value]) => (
        <input key={name} type="hidden" name={name} value={value} />
      ))}
      <div className="flex flex-col gap-3 sm:flex-row">
        <label className="min-w-0 flex-1">
          <span className="sr-only">{t.home.search}</span>
          <input
            name="q"
            type="search"
            defaultValue={queryValue(query, 'q')}
            placeholder={t.home.search}
            className="w-full min-w-0 rounded-xl border border-transparent px-4 py-3 outline-none placeholder:text-slate-400 focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700"
          />
        </label>
        <button className="rounded-xl bg-emerald-900 px-6 py-3 font-semibold text-white hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2">
          {t.home.searchButton}
        </button>
      </div>

      <div className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <label className={labelClass}>
          {t.filters.minPrice}
          <input
            name="min_price"
            type="number"
            min="0"
            inputMode="numeric"
            defaultValue={queryValue(query, 'min_price')}
            className={`mt-1 w-full ${controlClass}`}
          />
        </label>
        <label className={labelClass}>
          {t.filters.maxPrice}
          <input
            name="max_price"
            type="number"
            min="0"
            inputMode="numeric"
            defaultValue={queryValue(query, 'max_price')}
            className={`mt-1 w-full ${controlClass}`}
          />
        </label>
        <label className={labelClass}>
          {t.filters.period}
          <select
            name="rental_period"
            defaultValue={queryValue(query, 'rental_period')}
            className={`mt-1 w-full ${controlClass}`}
          >
            <option value="">{t.filters.any}</option>
            <option value="monthly">{t.filters.monthly}</option>
            <option value="weekly">{t.filters.weekly}</option>
            <option value="daily">{t.filters.daily}</option>
            <option value="yearly">{t.filters.yearly}</option>
          </select>
        </label>
        <label className={labelClass}>
          {t.filters.minBedrooms}
          <input
            name="bedrooms"
            type="number"
            min="0"
            inputMode="numeric"
            defaultValue={queryValue(query, 'bedrooms')}
            className={`mt-1 w-full ${controlClass}`}
          />
        </label>

        {!isFixed('property_type_id') && (
          <label className={labelClass}>
            {t.filters.category}
            <select
              name="property_type_id"
              defaultValue={queryValue(query, 'property_type_id')}
              className={`mt-1 w-full ${controlClass}`}
            >
              <option value="">{t.filters.any}</option>
              {catalogs.propertyTypes.map((type) => (
                <option key={type.id} value={type.id}>
                  {type.name}
                </option>
              ))}
            </select>
          </label>
        )}

        {!isFixed('location_id') && (
          <label className={labelClass}>
            {t.filters.city}
            <select
              name="location_id"
              defaultValue={queryValue(query, 'location_id')}
              className={`mt-1 w-full ${controlClass}`}
            >
              <option value="">{t.filters.any}</option>
              {catalogs.locations.map((location) => (
                <option key={location.id} value={location.id}>
                  {location.name}
                </option>
              ))}
            </select>
          </label>
        )}

        {!isFixed('university_id') && (
          <UniversityRadiusFilter
            universities={catalogs.universities}
            selectedUniversity={queryValue(query, 'university_id')}
            distance={queryValue(query, 'max_distance_km')}
            labels={{
              university: t.filters.university,
              distance: t.filters.distance,
              any: t.filters.any,
              required: t.filters.distanceHint,
            }}
          />
        )}

        <label className={labelClass}>
          {t.filters.availableOn}
          <input
            name="available_on"
            type="date"
            defaultValue={queryValue(query, 'available_on')}
            className={`mt-1 w-full ${controlClass}`}
          />
        </label>

        <label className={labelClass}>
          {t.filters.sort}
          <select
            name="sort"
            defaultValue={queryValue(query, 'sort')}
            className={`mt-1 w-full ${controlClass}`}
          >
            <option value="newest">{t.filters.newest}</option>
            <option value="price_asc">{t.filters.priceLow}</option>
            <option value="price_desc">{t.filters.priceHigh}</option>
            <option value="featured">{t.filters.featured}</option>
          </select>
        </label>
      </div>

      {catalogs.amenities.length > 0 && (
        <details className="mt-4 rounded-xl border border-slate-200 p-3">
          <summary className="cursor-pointer text-sm font-medium text-slate-700">
            {t.filters.amenities}
          </summary>
          <fieldset className="mt-3">
            <legend className="sr-only">{t.filters.amenities}</legend>
            <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
              {catalogs.amenities.map((amenity) => (
                <label key={amenity.id} className="flex items-center gap-2 text-sm text-slate-700">
                  <input
                    type="checkbox"
                    name="amenity_ids"
                    value={amenity.id}
                    defaultChecked={selectedAmenities.includes(String(amenity.id))}
                    className="size-4 rounded border-slate-300 text-emerald-800 focus:ring-emerald-700"
                  />
                  {amenity.name}
                </label>
              ))}
            </div>
          </fieldset>
        </details>
      )}

      <div className="mt-4 flex flex-wrap items-center gap-4">
        <button className="rounded-lg bg-emerald-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2">
          {t.home.searchButton}
        </button>
        <Link href={actionPath} className="text-sm text-slate-600 underline hover:text-emerald-800">
          {t.home.clearFilters}
        </Link>
      </div>
    </form>
  );
}
