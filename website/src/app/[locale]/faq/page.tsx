import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { StaticPage, StaticSection } from '@/components/site/StaticPage';
import { isLocale } from '@/lib/i18n';
import { alternatesFor } from '@/lib/site';

const content = {
  en: {
    title: 'Frequently asked questions',
    intro: 'Short answers about searching and listing student homes.',
    items: [
      {
        question: 'How do I search for a home?',
        answer:
          'Use the search bar for a keyword, then narrow results by city, university distance, category, price, rental period, bedrooms, amenities and availability date.',
      },
      {
        question: 'What is the difference between a room and a bed?',
        answer:
          'A room listing rents the whole room. A bed listing rents one bed inside a shared room; the unit page shows how many beds are available.',
      },
      {
        question: 'How do I know the address?',
        answer:
          'Some owners hide the exact address. You still see the city and nearby places, and the owner shares the full address during the booking conversation.',
      },
      {
        question: 'Where do I manage my listings?',
        answer:
          'Owners and students sign in to their dashboards. Owners manage properties, units, rooms, beds and listings there.',
      },
    ],
    placeholder: 'More answers arrive with the content-management screens in Phase 8.',
  },
  ar: {
    title: 'الأسئلة الشائعة',
    intro: 'إجابات قصيرة عن البحث ونشر مساكن الطلاب.',
    items: [
      {
        question: 'كيف أبحث عن سكن؟',
        answer:
          'استخدم شريط البحث بكلمة مفتاحية، ثم ضيّق النتائج حسب المدينة والمسافة من الجامعة والفئة والسعر ومدة الإيجار وعدد الغرف والمرافق وتاريخ الإتاحة.',
      },
      {
        question: 'ما الفرق بين غرفة وسرير؟',
        answer:
          'إعلان الغرفة يؤجّر الغرفة كاملة. إعلان السرير يؤجّر سريراً واحداً داخل غرفة مشتركة؛ وتعرض صفحة الوحدة عدد الأسرّة المتاحة.',
      },
      {
        question: 'كيف أعرف العنوان؟',
        answer:
          'بعض المالكين يخفون العنوان الدقيق. سترى المدينة والأماكن القريبة، ويشارك المالك العنوان الكامل أثناء محادثة الحجز.',
      },
      {
        question: 'أين أدير إعلاناتي؟',
        answer:
          'يسجّل المالكون والطلاب الدخول إلى لوحات التحكم. يدير المالكون العقارات والوحدات والغرف والأسرّة والإعلانات هناك.',
      },
    ],
    placeholder: 'ستصل إجابات إضافية مع شاشات إدارة المحتوى في المرحلة الثامنة.',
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
    alternates: alternatesFor(locale, '/faq'),
  };
}

export default async function FaqPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const t = content[locale];

  return (
    <StaticPage locale={locale} pathAfterLocale="/faq" title={t.title} intro={t.intro}>
      {t.items.map((item) => (
        <StaticSection key={item.question} heading={item.question}>
          <p>{item.answer}</p>
        </StaticSection>
      ))}
      <p className="text-sm text-slate-500">{t.placeholder}</p>
    </StaticPage>
  );
}
