'use client';

import { useState } from 'react';
import { resendVerificationEmail } from '@/lib/api/auth';

export function VerifyEmailBanner() {
  const [status, setStatus] = useState<'idle' | 'sending' | 'sent' | 'error'>('idle');

  const resend = async () => {
    setStatus('sending');
    try {
      await resendVerificationEmail();
      setStatus('sent');
    } catch {
      setStatus('error');
    }
  };

  return (
    <div
      role="status"
      className="bg-amber-50 dark:bg-amber-950/40 border-b border-amber-200 dark:border-amber-900 px-4 py-2 text-sm text-amber-900 dark:text-amber-200"
    >
      Please verify your email address.{' '}
      {status === 'sent' ? (
        'A new link has been sent.'
      ) : (
        <button
          type="button"
          onClick={resend}
          disabled={status === 'sending'}
          className="font-medium underline disabled:opacity-60"
        >
          {status === 'sending' ? 'Sending...' : 'Resend verification email'}
        </button>
      )}
      {status === 'error' && (
        <span className="ml-2 text-red-700 dark:text-red-300">
          Could not send. Try again shortly.
        </span>
      )}
    </div>
  );
}
