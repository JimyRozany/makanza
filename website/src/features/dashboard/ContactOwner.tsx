'use client';

import { useMutation } from '@tanstack/react-query';
import Link from 'next/link';
import { useState } from 'react';
import { MESSAGE_MAX_LENGTH, startConversation } from '@/lib/api/messaging';
import { useT } from './i18n';
import { btn, errMsg, field } from './ui';

/** UX only: Laravel enforces the student role and that the listing is published. */
export function ContactOwner({ listingId }: { listingId: number }) {
  const { t } = useT();
  const [body, setBody] = useState('');
  const m = useMutation({ mutationFn: () => startConversation(listingId, body.trim()), onSuccess: () => setBody('') });
  const unauth = m.error && (m.error as { statusCode?: number }).statusCode === 401;

  return (
    <div className="space-y-2">
      <textarea
        aria-label={t('contactOwner')} placeholder={t('contactOwner')} rows={2} maxLength={MESSAGE_MAX_LENGTH}
        className={`${field} w-full`} value={body} onChange={(e) => setBody(e.target.value)}
      />
      <div className="flex items-center gap-3">
        <button type="button" className={btn} disabled={m.isPending || !body.trim()} onClick={() => m.mutate()}>{t('send')}</button>
        {m.isSuccess && <Link href="/tenant/conversations" className="text-sm underline">{t('messageSent')}</Link>}
      </div>
      {m.error && <p role="alert" className="text-sm text-red-700">{unauth ? t('signIn') : errMsg(m.error, t('error'))}</p>}
    </div>
  );
}
