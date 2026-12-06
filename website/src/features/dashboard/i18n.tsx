'use client';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { createContext, useContext, useState, useSyncExternalStore, type ReactNode } from 'react';

type Lang = 'en' | 'ar';

const dict = {
  en: {
    bookings: 'Bookings', rentals: 'Rentals', payments: 'Payments', favorites: 'Favorites',
    notifications: 'Notifications', overview: 'Overview', loading: 'Loading…', empty: 'Nothing here yet.',
    error: 'Something went wrong.', retry: 'Retry', cancel: 'Cancel', accept: 'Accept', reject: 'Reject',
    complete: 'Create rental', startDate: 'Start date', endDate: 'End date', student: 'Student',
    listing: 'Listing', status: 'Status', due: 'Due', amount: 'Amount', reportPaid: 'I paid',
    confirm: 'Confirm received', method: 'Method', cash: 'Cash', bank: 'Bank transfer', markAllRead: 'Mark all read',
    book: 'Request booking', booked: 'Booking requested', message: 'Message (optional)', signIn: 'Sign in as a student to book.',
    save: 'Save', saved: 'Saved', unavailable: 'No longer available', language: 'العربية', send: 'Send',
    startAppt: 'Propose viewing', viewings: 'Viewings', contracts: 'Contracts', upload: 'Upload contract', download: 'Download', refunds: 'Refunds', requestRefund: 'Request refund', reason: 'Reason', complete2: 'Mark done', noShow: 'No-show', starts: 'Start', ends: 'End', proposed: 'Proposed by the other party', fileHint: 'PDF or image',
    expires: 'Expires', price: 'Price', period: 'Period', owner: 'Owner', unread: 'unread', save2: 'Remove',
    conversations: 'Messages', typeMessage: 'Type a message', loadOlder: 'Load older messages', selectConversation: 'Select a conversation.', contactOwner: 'Message the owner', messageSent: 'Message sent — open conversations',
    writeReview: 'Write a review', reviewComment: 'Review comment', reviewSaved: 'Review saved', rating: 'Rating',
    maintenance: 'Maintenance', maintenanceTitle: 'Title', maintenanceDescription: 'Description', maintenanceCategory: 'Category', createMaintenance: 'Create request', addComment: 'Add comment', uploadAttachment: 'Upload attachment',
    support: 'Support', supportType: 'Type', supportSubject: 'Subject', supportDescription: 'Description', createSupport: 'Create support case', reopenSupport: 'Reopen',
  },
  ar: {
    bookings: 'الحجوزات', rentals: 'الإيجارات', payments: 'المدفوعات', favorites: 'المفضلة',
    notifications: 'الإشعارات', overview: 'نظرة عامة', loading: 'جارٍ التحميل…', empty: 'لا يوجد شيء بعد.',
    error: 'حدث خطأ ما.', retry: 'إعادة المحاولة', cancel: 'إلغاء', accept: 'قبول', reject: 'رفض',
    complete: 'إنشاء الإيجار', startDate: 'تاريخ البدء', endDate: 'تاريخ الانتهاء', student: 'الطالب',
    listing: 'الإعلان', status: 'الحالة', due: 'الاستحقاق', amount: 'المبلغ', reportPaid: 'لقد دفعت',
    confirm: 'تأكيد الاستلام', method: 'الطريقة', cash: 'نقدًا', bank: 'تحويل بنكي', markAllRead: 'تحديد الكل كمقروء',
    book: 'طلب حجز', booked: 'تم إرسال طلب الحجز', message: 'رسالة (اختياري)', signIn: 'سجّل الدخول كطالب للحجز.',
    save: 'حفظ', saved: 'تم الحفظ', unavailable: 'لم يعد متاحًا', language: 'English', send: 'إرسال',
    startAppt: 'اقتراح معاينة', viewings: 'المعاينات', contracts: 'العقود', upload: 'رفع عقد', download: 'تنزيل', refunds: 'الاستردادات', requestRefund: 'طلب استرداد', reason: 'السبب', complete2: 'تمت', noShow: 'لم يحضر', starts: 'البداية', ends: 'النهاية', proposed: 'اقتراح من الطرف الآخر', fileHint: 'PDF أو صورة',
    expires: 'ينتهي', price: 'السعر', period: 'الفترة', owner: 'المالك', unread: 'غير مقروء', save2: 'إزالة',
    conversations: 'الرسائل', typeMessage: 'اكتب رسالة', loadOlder: 'تحميل رسائل أقدم', selectConversation: 'اختر محادثة.', contactOwner: 'راسل المالك', messageSent: 'تم إرسال الرسالة — افتح المحادثات',
    writeReview: 'كتابة تقييم', reviewComment: 'تعليق التقييم', reviewSaved: 'تم حفظ التقييم', rating: 'التقييم',
    maintenance: 'الصيانة', maintenanceTitle: 'العنوان', maintenanceDescription: 'الوصف', maintenanceCategory: 'الفئة', createMaintenance: 'إنشاء طلب صيانة', addComment: 'إضافة تعليق', uploadAttachment: 'رفع مرفق',
    support: 'الدعم', supportType: 'النوع', supportSubject: 'الموضوع', supportDescription: 'الوصف', createSupport: 'إنشاء طلب دعم', reopenSupport: 'إعادة فتح',
  },
} as const;

export type Key = keyof (typeof dict)['en'];
const Ctx = createContext<{ lang: Lang; t: (k: Key) => string }>({ lang: 'en', t: (k) => dict.en[k] });
export const useT = () => useContext(Ctx);

const listeners = new Set<() => void>();
const subscribeLang = (cb: () => void) => {
  listeners.add(cb);
  return () => void listeners.delete(cb);
};
function readLang(): Lang {
  try {
    return localStorage.getItem('dash_lang') === 'ar' ? 'ar' : 'en';
  } catch {
    return 'en';
  }
}

/** Dashboard-only language + data layer. Language preference is cosmetic; authorization is server-side. */
export function DashboardProviders({ children }: { children: ReactNode }) {
  const [client] = useState(() => new QueryClient({ defaultOptions: { queries: { retry: 1, staleTime: 15_000 } } }));
  const lang = useSyncExternalStore(subscribeLang, readLang, () => 'en' as Lang);
  const toggle = () => {
    try {
      localStorage.setItem('dash_lang', lang === 'en' ? 'ar' : 'en');
    } catch {
      /* storage unavailable: preference not persisted */
    }
    listeners.forEach((l) => l());
  };
  return (
    <QueryClientProvider client={client}>
      <Ctx.Provider value={{ lang, t: (k) => dict[lang][k] }}>
        <div lang={lang} dir={lang === 'ar' ? 'rtl' : 'ltr'}>
          <button type="button" onClick={toggle} className="mb-3 text-sm underline text-zinc-600 dark:text-zinc-400">
            {dict[lang].language}
          </button>
          {children}
        </div>
      </Ctx.Provider>
    </QueryClientProvider>
  );
}
