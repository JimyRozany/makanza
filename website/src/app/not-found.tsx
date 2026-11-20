import Link from 'next/link';

export default function NotFound() {
  return (
    <main className="mx-auto flex min-h-[60vh] max-w-2xl flex-col justify-center px-5 py-16">
      <p className="text-sm font-semibold text-emerald-800">404</p>
      <h1 className="mt-2 text-3xl font-semibold tracking-tight">
        Page not found · الصفحة غير موجودة
      </h1>
      <p className="mt-3 text-slate-600">
        The page you are looking for does not exist. · الصفحة التي تبحث عنها غير موجودة.
      </p>
      <div className="mt-6 flex gap-3">
        <Link
          href="/en"
          className="rounded-lg bg-emerald-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2"
        >
          English
        </Link>
        <Link
          href="/ar"
          className="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-medium text-slate-700 hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700"
        >
          العربية
        </Link>
      </div>
    </main>
  );
}
