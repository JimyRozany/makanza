import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { StaticPage, StaticSection } from '@/components/site/StaticPage';
import { isLocale } from '@/lib/i18n';
import { alternatesFor } from '@/lib/site';

const content = {
  en: {
    title: 'Privacy policy',
    intro: 'How Makanza handles personal data.',
    sections: [
      {
        heading: 'Placeholder content',
        body: 'The final privacy policy text is provided by the platform owner and published through the content-management screens in Phase 8. This placeholder must not be treated as the legal policy.',
      },
      {
        heading: 'What the platform stores today',
        body: 'Account details (name, email, phone, locale), student profile data (university, faculty, year of study) and listing content. Contact details of owners are shown only where the product requires them.',
      },
      {
        heading: 'Access',
        body: 'Private documents and verification files are stored on a private disk and are served only through authorized endpoints.',
      },
    ],
  },
  ar: {
    title: 'سياسة الخصوصية',
    intro: 'كيف تتعامل مكانزة مع البيانات الشخصية.',
    sections: [
      {
        heading: 'محتوى مؤقت',
        body: 'يقدّم مالك المنصة نص سياسة الخصوصية النهائي وينشر عبر شاشات إدارة المحتوى في المرحلة الثامنة. هذا النص المؤقت ليس السياسة القانونية.',
      },
      {
        heading: 'ما تحتفظ به المنصة حالياً',
        body: 'بيانات الحساب (الاسم والبريد والهاتف واللغة)، وبيانات ملف الطالب (الجامعة والكلية والسنة الدراسية)، ومحتوى الإعلانات. تُعرض بيانات تواصل المالكين فقط عند الحاجة.',
      },
      {
        heading: 'الوصول',
        body: 'تُخزّن المستندات الخاصة وملفات التوثيق على قرص خاص ولا تُقدَّم إلا عبر نقاط وصول مصرّح بها.',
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
    alternates: alternatesFor(locale, '/privacy'),
  };
}

export default async function PrivacyPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const t = content[locale];

  return (
    <StaticPage locale={locale} pathAfterLocale="/privacy" title={t.title} intro={t.intro}>
      {t.sections.map((section) => (
        <StaticSection key={section.heading} heading={section.heading}>
          <p>{section.body}</p>
        </StaticSection>
      ))}
    </StaticPage>
  );
}
