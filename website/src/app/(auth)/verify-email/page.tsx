import { Suspense } from 'react';
import type { Metadata } from 'next';
import { AuthCard } from '@/components/ui/FormField';
import { VerifyEmailStatus } from '@/features/auth/components/VerifyEmailStatus';

export const metadata: Metadata = { title: 'Verify email', robots: { index: false } };

type SearchParams = Promise<{ id?: string; hash?: string; expires?: string; signature?: string }>;

async function VerifyContent({ searchParams }: { searchParams: SearchParams }) {
  const params = await searchParams;
  return <VerifyEmailStatus {...params} />;
}

export default function VerifyEmailPage({ searchParams }: { searchParams: SearchParams }) {
  return (
    <AuthCard title="Email verification">
      <Suspense fallback={<p role="status">Loading…</p>}>
        <VerifyContent searchParams={searchParams} />
      </Suspense>
    </AuthCard>
  );
}
