export default function Loading() {
  return (
    <div className="min-h-screen bg-[#f7f8f5] p-5 sm:p-8" role="status" aria-live="polite">
      <span className="sr-only">Loading…</span>
      <div className="mx-auto max-w-7xl animate-pulse space-y-6">
        <div className="h-8 w-40 rounded bg-slate-200" />
        <div className="h-16 max-w-2xl rounded-2xl bg-slate-200" />
        <div className="h-40 max-w-5xl rounded-2xl bg-white ring-1 ring-slate-200" />
        <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
          {Array.from({ length: 6 }).map((_, index) => (
            <div key={index} className="h-72 rounded-2xl bg-white ring-1 ring-slate-200" />
          ))}
        </div>
      </div>
    </div>
  );
}
