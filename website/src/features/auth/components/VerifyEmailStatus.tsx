'use client';

import { useEffect, useState } from 'react';
import Link from 'next/link';
import { verifyEmail, VerifyEmailParams } from '@/lib/api/auth';
import { ApiClientError } from '@/lib/api/client';
import { Alert } from '@/components/ui/FormField';

type State =
  { kind: 'loading' } | { kind: 'success'; message: string } | { kind: 'error'; message: string };

export function VerifyEmailStatus(params: Partial<VerifyEmailParams>) {
  const { id, hash, expires, signature } = params;
  const complete = Boolean(id && hash && expires && signature);
  const [state, setState] = useState<State>(
    complete
      ? { kind: 'loading' }
      : { kind: 'error', message: 'This verification link is incomplete.' },
  );

  useEffect(() => {
    if (!complete) return;
    let cancelled = false;
    verifyEmail({ id: id!, hash: hash!, expires: expires!, signature: signature! })
      .then((res) => !cancelled && setState({ kind: 'success', message: res.data.message }))
      .catch((err) => {
        if (cancelled) return;
        const message =
          err instanceof ApiClientError && err.statusCode === 403
            ? 'This verification link is invalid or has expired. Sign in and request a new one.'
            : 'We could not verify your email. Please try again.';
        setState({ kind: 'error', message });
      });
    return () => {
      cancelled = true;
    };
  }, [complete, id, hash, expires, signature]);

  return (
    <>
      {state.kind === 'loading' && (
        <p role="status" className="text-center text-zinc-600 dark:text-zinc-400">
          Verifying your email…
        </p>
      )}
      {state.kind === 'success' && <Alert tone="success">{state.message}</Alert>}
      {state.kind === 'error' && <Alert tone="error">{state.message}</Alert>}
      {state.kind !== 'loading' && (
        <Link
          href="/login"
          className="block text-center text-blue-600 hover:underline dark:text-blue-400 font-medium"
        >
          Continue to sign in
        </Link>
      )}
    </>
  );
}
