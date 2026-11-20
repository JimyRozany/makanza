import Link from 'next/link';
import type { Locale } from '@/lib/i18n';
import { siteCopy } from '@/lib/i18n';
import { queryHref, type SearchQuery } from '@/features/search/search';

export function Pagination({
  locale,
  basePath,
  query,
  currentPage,
  lastPage,
}: {
  locale: Locale;
  basePath: string;
  query: SearchQuery;
  currentPage: number;
  lastPage: number;
}) {
  if (lastPage <= 1) return null;
  const t = siteCopy(locale);
  const previousHref = queryHref(basePath, query, { page: String(currentPage - 1) });
  const nextHref = queryHref(basePath, query, { page: String(currentPage + 1) });

  return (
    <nav aria-label={t.pagination.label} className="mt-8 flex items-center justify-between gap-4">
      <div className="w-28">
        {currentPage > 1 ? (
          <Link
            href={previousHref}
            rel="prev"
            className="inline-block rounded-lg border border-slate-300 px-4 py-2 text-sm hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700"
          >
            {t.pagination.previous}
          </Link>
        ) : null}
      </div>
      <span className="text-sm text-slate-600" aria-current="page">
        {t.pagination.page} {currentPage} / {lastPage}
      </span>
      <div className="w-28 text-end">
        {currentPage < lastPage ? (
          <Link
            href={nextHref}
            rel="next"
            className="inline-block rounded-lg border border-slate-300 px-4 py-2 text-sm hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700"
          >
            {t.pagination.next}
          </Link>
        ) : null}
      </div>
    </nav>
  );
}
