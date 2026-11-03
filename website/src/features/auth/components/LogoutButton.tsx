'use client';

import { useState } from 'react';
import { useRouter } from 'next/navigation';
import { logoutUser } from '@/lib/api/auth';

export function LogoutButton() {
  const router = useRouter();
  const [pending, setPending] = useState(false);

  const onClick = async () => {
    setPending(true);
    try {
      await logoutUser();
    } catch {
      // Even if the API call fails (e.g. session already expired), leave the dashboard.
    } finally {
      router.replace('/login');
      router.refresh();
    }
  };

  return (
    <button
      type="button"
      onClick={onClick}
      disabled={pending}
      className="text-sm font-medium text-zinc-700 dark:text-zinc-300 hover:underline disabled:opacity-60"
    >
      {pending ? 'Signing out...' : 'Sign out'}
    </button>
  );
}
