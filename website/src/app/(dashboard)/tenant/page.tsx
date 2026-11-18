import type { Metadata } from 'next';

export const metadata: Metadata = { title: 'Student dashboard' };

export default function Page() {
  return (
    <section>
      <h1 className="text-xl font-semibold text-zinc-900 dark:text-zinc-100">Your rentals</h1>
      <p className="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
        You are signed in. Features for this dashboard are added in later phases.
      </p>
    </section>
  );
}
