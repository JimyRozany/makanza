export const locales = ['en', 'ar'] as const;
export type Locale = (typeof locales)[number];

export function isLocale(value: string): value is Locale {
  return (locales as readonly string[]).includes(value);
}

export type SiteCopy = {
  brand: string;
  skipToContent: string;
  nav: { signIn: string; listHome: string; language: string; languageLabel: string };
  footer: {
    explore: string;
    cities: string;
    universities: string;
    categories: string;
    about: string;
    contact: string;
    privacy: string;
    terms: string;
    faq: string;
    rights: string;
  };
  home: {
    eyebrow: string;
    title: string;
    subtitle: string;
    search: string;
    searchButton: string;
    latest: string;
    results: string;
    empty: string;
    unavailable: string;
    details: string;
    clearFilters: string;
  };
  filters: {
    minPrice: string;
    maxPrice: string;
    period: string;
    any: string;
    monthly: string;
    weekly: string;
    daily: string;
    yearly: string;
    minBedrooms: string;
    category: string;
    city: string;
    university: string;
    distance: string;
    distanceHint: string;
    amenities: string;
    availableOn: string;
    sort: string;
    newest: string;
    priceLow: string;
    priceHigh: string;
    featured: string;
  };
  card: {
    per: string;
    month: string;
    week: string;
    day: string;
    year: string;
    bedrooms: string;
    baths: string;
    availableFrom: string;
    featured: string;
  };
  pagination: { previous: string; next: string; page: string; label: string };
  listing: {
    back: string;
    unavailable: string;
    home: string;
    rent: string;
    deposit: string;
    availableFrom: string;
    availableUntil: string;
    bedrooms: string;
    bathrooms: string;
    area: string;
    furnishing: string;
    nearby: string;
    amenities: string;
    roomsSummary: string;
    bedsSummary: string;
    availableOf: string;
    owner: string;
    verifiedOwner: string;
    noDescription: string;
    reviews: string;
    noReviews: string;
    rating: string;
  };
  catalog: {
    cities: string;
    universities: string;
    categories: string;
    homes: string;
    noResults: string;
    unavailable: string;
    faculties: string;
    backHome: string;
  };
  errors: {
    notFoundTitle: string;
    notFoundBody: string;
    errorTitle: string;
    errorBody: string;
    retry: string;
    home: string;
    loading: string;
  };
};

const copy: Record<Locale, SiteCopy> = {
  en: {
    brand: 'Makanza',
    skipToContent: 'Skip to content',
    nav: {
      signIn: 'Sign in',
      listHome: 'List a home',
      language: 'عربي',
      languageLabel: 'Switch to Arabic',
    },
    footer: {
      explore: 'Explore student homes',
      cities: 'Cities',
      universities: 'Universities',
      categories: 'Categories',
      about: 'About',
      contact: 'Contact',
      privacy: 'Privacy',
      terms: 'Terms',
      faq: 'FAQ',
      rights: 'Makanza. Student housing.',
    },
    home: {
      eyebrow: 'Student homes, made easier',
      title: 'Find a place to feel at home.',
      subtitle: 'Explore student-friendly homes near your campus.',
      search: 'Search by area or keyword',
      searchButton: 'Search homes',
      latest: 'Homes for students',
      results: 'available homes',
      empty: 'No homes match these filters yet.',
      unavailable: 'Listings are temporarily unavailable.',
      details: 'View home',
      clearFilters: 'Clear filters',
    },
    filters: {
      minPrice: 'Min price',
      maxPrice: 'Max price',
      period: 'Rental period',
      any: 'Any',
      monthly: 'Monthly',
      weekly: 'Weekly',
      daily: 'Daily',
      yearly: 'Yearly',
      minBedrooms: 'Minimum bedrooms',
      category: 'Category',
      city: 'City',
      university: 'University',
      distance: 'Within (km)',
      distanceHint: 'Choose a university and radius together.',
      amenities: 'Amenities',
      availableOn: 'Available on',
      sort: 'Sort by',
      newest: 'Newest',
      priceLow: 'Price: low to high',
      priceHigh: 'Price: high to low',
      featured: 'Featured first',
    },
    card: {
      per: 'per',
      month: 'month',
      week: 'week',
      day: 'day',
      year: 'year',
      bedrooms: 'beds',
      baths: 'baths',
      availableFrom: 'Available',
      featured: 'Featured',
    },
    pagination: { previous: 'Previous', next: 'Next', page: 'Page', label: 'Search result pages' },
    listing: {
      back: 'Back to homes',
      unavailable: 'This home is unavailable.',
      home: 'Home',
      rent: 'Rent',
      deposit: 'Deposit',
      availableFrom: 'Available from',
      availableUntil: 'Available until',
      bedrooms: 'Bedrooms',
      bathrooms: 'Bathrooms',
      area: 'Area',
      furnishing: 'Furnishing',
      nearby: 'Nearby places',
      amenities: 'Amenities',
      roomsSummary: 'Rooms in this unit',
      bedsSummary: 'Beds in this unit',
      availableOf: 'available',
      owner: 'Listed by',
      verifiedOwner: 'Verified owner',
      noDescription: 'Contact the host to learn more about this home.',
      reviews: 'Reviews',
      noReviews: 'No reviews yet.',
      rating: 'Rating',
    },
    catalog: {
      cities: 'Student homes by city',
      universities: 'Student homes near universities',
      categories: 'Student homes by category',
      homes: 'homes',
      noResults: 'No homes in this place yet.',
      unavailable: 'This page is temporarily unavailable.',
      faculties: 'Faculties',
      backHome: 'Back to all homes',
    },
    errors: {
      notFoundTitle: 'Page not found',
      notFoundBody: 'The page you are looking for does not exist or is no longer available.',
      errorTitle: 'Something went wrong',
      errorBody: 'We could not load this page. Please try again.',
      retry: 'Try again',
      home: 'Back to homes',
      loading: 'Loading homes…',
    },
  },
  ar: {
    brand: 'مكانزة',
    skipToContent: 'انتقل إلى المحتوى',
    nav: {
      signIn: 'تسجيل الدخول',
      listHome: 'أضف سكناً',
      language: 'EN',
      languageLabel: 'التبديل إلى الإنجليزية',
    },
    footer: {
      explore: 'استكشف مساكن الطلاب',
      cities: 'المدن',
      universities: 'الجامعات',
      categories: 'الفئات',
      about: 'عن المنصة',
      contact: 'اتصل بنا',
      privacy: 'الخصوصية',
      terms: 'الشروط',
      faq: 'الأسئلة الشائعة',
      rights: 'مكانزة. سكن الطلاب.',
    },
    home: {
      eyebrow: 'سكن الطلاب أصبح أسهل',
      title: 'اعثر على مكان يشبه بيتك.',
      subtitle: 'اكتشف مساكن مناسبة للطلاب بالقرب من جامعتك.',
      search: 'ابحث بالمنطقة أو بكلمة',
      searchButton: 'ابحث عن سكن',
      latest: 'مساكن للطلاب',
      results: 'سكن متاح',
      empty: 'لا توجد مساكن تطابق خيارات البحث حالياً.',
      unavailable: 'الإعلانات غير متاحة مؤقتاً.',
      details: 'عرض السكن',
      clearFilters: 'مسح عوامل التصفية',
    },
    filters: {
      minPrice: 'أقل سعر',
      maxPrice: 'أعلى سعر',
      period: 'مدة الإيجار',
      any: 'الكل',
      monthly: 'شهري',
      weekly: 'أسبوعي',
      daily: 'يومي',
      yearly: 'سنوي',
      minBedrooms: 'الحد الأدنى لغرف النوم',
      category: 'الفئة',
      city: 'المدينة',
      university: 'الجامعة',
      distance: 'ضمن (كم)',
      distanceHint: 'اختر الجامعة ونطاق المسافة معاً.',
      amenities: 'المرافق',
      availableOn: 'متاح في',
      sort: 'ترتيب حسب',
      newest: 'الأحدث',
      priceLow: 'السعر: من الأقل للأعلى',
      priceHigh: 'السعر: من الأعلى للأقل',
      featured: 'المميز أولاً',
    },
    card: {
      per: 'لكل',
      month: 'شهر',
      week: 'أسبوع',
      day: 'يوم',
      year: 'سنة',
      bedrooms: 'غرف',
      baths: 'حمامات',
      availableFrom: 'متاح',
      featured: 'مميز',
    },
    pagination: { previous: 'السابق', next: 'التالي', page: 'صفحة', label: 'صفحات نتائج البحث' },
    listing: {
      back: 'العودة إلى المساكن',
      unavailable: 'هذا السكن غير متاح.',
      home: 'السكن',
      rent: 'الإيجار',
      deposit: 'التأمين',
      availableFrom: 'متاح من',
      availableUntil: 'متاح حتى',
      bedrooms: 'غرف النوم',
      bathrooms: 'الحمامات',
      area: 'المساحة',
      furnishing: 'التأثيث',
      nearby: 'أماكن قريبة',
      amenities: 'المرافق',
      roomsSummary: 'غرف هذه الوحدة',
      bedsSummary: 'أسرّة هذه الوحدة',
      availableOf: 'متاح',
      owner: 'أعلن بواسطة',
      verifiedOwner: 'مالك موثّق',
      noDescription: 'تواصل مع المضيف لمعرفة المزيد عن هذا السكن.',
      reviews: 'التقييمات',
      noReviews: 'لا توجد تقييمات بعد.',
      rating: 'التقييم',
    },
    catalog: {
      cities: 'مساكن الطلاب حسب المدينة',
      universities: 'مساكن الطلاب بالقرب من الجامعات',
      categories: 'مساكن الطلاب حسب الفئة',
      homes: 'سكن',
      noResults: 'لا توجد مساكن في هذا المكان بعد.',
      unavailable: 'هذه الصفحة غير متاحة مؤقتاً.',
      faculties: 'الكليات',
      backHome: 'العودة إلى جميع المساكن',
    },
    errors: {
      notFoundTitle: 'الصفحة غير موجودة',
      notFoundBody: 'الصفحة التي تبحث عنها غير موجودة أو لم تعد متاحة.',
      errorTitle: 'حدث خطأ ما',
      errorBody: 'تعذر تحميل هذه الصفحة. حاول مرة أخرى.',
      retry: 'حاول مرة أخرى',
      home: 'العودة إلى المساكن',
      loading: 'جارٍ تحميل المساكن…',
    },
  },
};

export function siteCopy(locale: Locale): SiteCopy {
  return copy[locale];
}

/** BCP 47 locales used for number/date formatting. */
export function formattingLocale(locale: Locale): string {
  return locale === 'ar' ? 'ar-EG' : 'en-EG';
}

export function formatPrice(amount: string, locale: Locale): string {
  return new Intl.NumberFormat(formattingLocale(locale), { maximumFractionDigits: 0 }).format(
    Number(amount),
  );
}

export function rentalPeriodLabel(period: string, locale: Locale): string {
  const t = siteCopy(locale);
  const labels: Record<string, string> = {
    monthly: t.card.month,
    weekly: t.card.week,
    daily: t.card.day,
    yearly: t.card.year,
  };
  return labels[period] ?? period;
}

export function formatDate(value: string, locale: Locale): string {
  const date = new Date(`${value}T00:00:00Z`);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat(formattingLocale(locale), {
    dateStyle: 'medium',
    timeZone: 'UTC',
  }).format(date);
}
