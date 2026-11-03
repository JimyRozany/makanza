import Link from 'next/link';

export default function Home() {
  return (
    <main className="flex flex-1 flex-col items-center justify-center gap-6 p-8 text-center">
      <h1 className="text-3xl font-semibold text-zinc-900 dark:text-zinc-50">Rental Platform</h1>
      <p className="max-w-md text-zinc-600 dark:text-zinc-400">
        Find your next home, or list your property. Browsing and search arrive in a later phase.
      </p>
      <div className="flex gap-3">
        <Link
          href="/login"
          className="rounded-lg bg-blue-600 px-5 py-2.5 font-medium text-white hover:bg-blue-700"
        >
          Sign in
        </Link>
        <Link
          href="/register"
          className="rounded-lg border border-zinc-300 dark:border-zinc-700 px-5 py-2.5 font-medium text-zinc-800 dark:text-zinc-200"
        >
          Create account
        </Link>
      </div>
    </main>
  );
}
