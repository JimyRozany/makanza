import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { StaticPage, StaticSection } from '@/components/site/StaticPage';
import { isLocale } from '@/lib/i18n';
import { alternatesFor } from '@/lib/site';

const content = {
  en: {
    title: 'About Makanza',
    intro: 'Makanza helps students find housing that fits campus life.',
    sections: [
      {
        heading: 'Student housing, in one place',
        body: 'Browse whole units, private rooms and beds in shared homes, compare rent and nearby places, and contact the owner through the platform.',
      },
      {
        heading: 'Built for owners too',
        body: 'Owners publish properties, units, rooms and beds, manage availability, and follow booking requests from their dashboard.',
      },
      {
        heading: 'Placeholder content',
        body: 'This page carries placeholder text until the content-management screens arrive in Phase 8.',
      },
    ],
  },
  ar: {
    title: 'عن مكانزة',
    intro: 'تساعد مكانزة الطلاب على إيجاد سكن يناسب حياتهم الجامعية.',
    sections: [
      {
        heading: 'سكن الطلاب في مكان واحد',
        body: 'تصفح الوحدات الكاملة والغرف الخاصة والأسرّة في المساكن المشتركة، وقارن الإيجار والأماكن القريبة، وتواصل مع المالك عبر المنصة.',
      },
      {
        heading: 'مصممة للمالكين أيضاً',
        body: 'ينشر المالكون العقارات والوحدات والغرف والأسرّة، ويديرون الإتاحة ويتابعون طلبات الحجز من لوحة التحكم.',
      },
      {
        heading: 'محتوى مؤقت',
        body: 'تحتوي هذه الصفحة على نص مؤقت حتى تصل شاشات إدارة المحتوى في المرحلة الثامنة.',
      },
    ],
  },
} as const;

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
    alternates: alternatesFor(locale, '/about'),
  };
}

export default async function AboutPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const t = content[locale];

  return (
    <StaticPage locale={locale} pathAfterLocale="/about" title={t.title} intro={t.intro}>
      {t.sections.map((section) => (
        <StaticSection key={section.heading} heading={section.heading}>
          <p>{section.body}</p>
        </StaticSection>
      ))}
    </StaticPage>
  );
}
