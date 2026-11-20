import Link from 'next/link';
import type { Locale } from '@/lib/i18n';
import { siteCopy } from '@/lib/i18n';

export function SiteFooter({ locale }: { locale: Locale }) {
  const t = siteCopy(locale);
  const links = [
    { href: `/${locale}/cities`, label: t.footer.cities },
    { href: `/${locale}/universities`, label: t.footer.universities },
    { href: `/${locale}/categories`, label: t.footer.categories },
    { href: `/${locale}/about`, label: t.footer.about },
    { href: `/${locale}/contact`, label: t.footer.contact },
    { href: `/${locale}/faq`, label: t.footer.faq },
    { href: `/${locale}/privacy`, label: t.footer.privacy },
    { href: `/${locale}/terms`, label: t.footer.terms },
  ];

  return (
    <footer className="border-t border-slate-200 bg-white">
      <div className="mx-auto flex max-w-7xl flex-col gap-6 px-5 py-10 sm:px-8">
        <nav
          aria-label={t.footer.explore}
          className="flex flex-wrap gap-x-6 gap-y-3 text-sm text-slate-600"
        >
          {links.map((link) => (
            <Link
              key={link.href}
              href={link.href}
              className="hover:text-emerald-800 focus:outline-none focus-visible:underline"
            >
              {link.label}
            </Link>
          ))}
        </nav>
        <p className="text-sm text-slate-500">{t.footer.rights}</p>
      </div>
    </footer>
  );
}
