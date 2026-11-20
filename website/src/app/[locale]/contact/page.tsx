import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { StaticPage, StaticSection } from '@/components/site/StaticPage';
import { fetchPublicJson } from '@/lib/api/publicListings';
import { isLocale } from '@/lib/i18n';
import { alternatesFor } from '@/lib/site';

export const instant = false;

const content = {
  en: {
    title: 'Contact us',
    intro: 'Questions about a home, your account or listing a property? Reach the Makanza team.',
    heading: 'Support details',
    pending: 'Support contact details will appear here once the platform settings are filled in.',
    placeholder: 'The contact form arrives with the content-management screens in Phase 8.',
  },
  ar: {
    title: 'اتصل بنا',
    intro: 'أسئلة عن سكن أو حسابك أو نشر عقار؟ تواصل مع فريق مكانزة.',
    heading: 'بيانات الدعم',
    pending: 'ستظهر بيانات التواصل هنا بعد تعبئة إعدادات المنصة.',
    placeholder: 'سيصل نموذج التواصل مع شاشات إدارة المحتوى في المرحلة الثامنة.',
  },
} as const;

type PublicSettings = {
  support_email: string | null;
  support_phone: string | null;
  platform_name: string | null;
};

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  return {
    title: content[locale].title,
    description: content[locale].intro,
    alternates: alternatesFor(locale, '/contact'),
  };
}

export default async function ContactPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const t = content[locale];
  const settings = await fetchPublicJson<{ data: PublicSettings }>('/settings/public', locale);
  const email = settings?.data.support_email;
  const phone = settings?.data.support_phone;

  return (
    <StaticPage locale={locale} pathAfterLocale="/contact" title={t.title} intro={t.intro}>
      <StaticSection heading={t.heading}>
        {email || phone ? (
          <ul className="space-y-2">
            {email && (
              <li>
                <a className="text-emerald-900 underline" href={`mailto:${email}`}>
                  {email}
                </a>
              </li>
            )}
            {phone && (
              <li>
                <a
                  className="text-emerald-900 underline"
                  href={`tel:${phone.replace(/[^\d+]/g, '')}`}
                >
                  {phone}
                </a>
              </li>
            )}
          </ul>
        ) : (
          <p>{t.pending}</p>
        )}
        <p className="text-sm text-slate-500">{t.placeholder}</p>
      </StaticSection>
    </StaticPage>
  );
}
