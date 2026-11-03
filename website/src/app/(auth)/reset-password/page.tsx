import { Suspense } from 'react';
import type { Metadata } from 'next';
import Link from 'next/link';
import { AuthCard, Alert } from '@/components/ui/FormField';
import { ResetPasswordForm } from '@/features/auth/components/ResetPasswordForm';

export const metadata: Metadata = { title: 'Reset password', robots: { index: false } };

type SearchParams = Promise<{ token?: string; email?: string }>;

async function ResetPasswordContent({ searchParams }: { searchParams: SearchParams }) {
  const { token, email } = await searchParams;
  if (!token || !email) {
    return (
      <>
        <Alert tone="error">This reset link is invalid or incomplete.</Alert>
        <Link
          href="/forgot-password"
          className="block text-center text-blue-600 hover:underline dark:text-blue-400 font-medium"
        >
          Request a new link
        </Link>
      </>
    );
  }
  return <ResetPasswordForm token={token} email={email} />;
}

export default function ResetPasswordPage({ searchParams }: { searchParams: SearchParams }) {
  return (
    <AuthCard title="Choose a new password">
      <Suspense fallback={<p role="status">Loading…</p>}>
        <ResetPasswordContent searchParams={searchParams} />
      </Suspense>
    </AuthCard>
  );
}
