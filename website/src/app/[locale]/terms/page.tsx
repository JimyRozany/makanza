import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { StaticPage, StaticSection } from '@/components/site/StaticPage';
import { isLocale } from '@/lib/i18n';
import { alternatesFor } from '@/lib/site';

const content = {
  en: {
    title: 'Terms and conditions',
    intro: 'The rules for using Makanza.',
    sections: [
      {
        heading: 'Placeholder content',
        body: 'The final terms are provided by the platform owner and published through the content-management screens in Phase 8. This placeholder must not be treated as the legal terms.',
      },
      {
        heading: 'Accounts',
        body: 'Accounts are for students (role tenant) and owners (role landlord). Staff accounts are created by the platform team. Keep your login details private.',
      },
      {
        heading: 'Listings',
        body: 'Owners are responsible for the accuracy of their listings. Properties and listings are reviewed before publication and may be paused when they no longer meet the platform rules.',
      },
    ],
  },
  ar: {
    title: 'الشروط والأحكام',
    intro: 'قواعد استخدام منصة مكانزة.',
    sections: [
      {
        heading: 'محتوى مؤقت',
        body: 'يقدّم مالك المنصة الشروط النهائية وينشرها عبر شاشات إدارة المحتوى في المرحلة الثامنة. هذا النص المؤقت ليس الشروط القانونية.',
      },
      {
        heading: 'الحسابات',
        body: 'الحسابات مخصصة للطلاب (دور tenant) والمالكين (دور landlord). يُنشئ فريق المنصة حسابات الموظفين. احتفظ ببيانات الدخول خاصة.',
      },
      {
        heading: 'الإعلانات',
        body: 'المالكون مسؤولون عن دقة إعلاناتهم. تُراجع العقارات والإعلانات قبل النشر وقد تُوقَف مؤقتاً عند عدم استيفائها قواعد المنصة.',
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
    alternates: alternatesFor(locale, '/terms'),
  };
}

export default async function TermsPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const t = content[locale];

  return (
    <StaticPage locale={locale} pathAfterLocale="/terms" title={t.title} intro={t.intro}>
      {t.sections.map((section) => (
        <StaticSection key={section.heading} heading={section.heading}>
          <p>{section.body}</p>
        </StaticSection>
      ))}
    </StaticPage>
  );
}
