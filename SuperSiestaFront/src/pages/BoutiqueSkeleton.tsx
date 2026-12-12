export default function BoutiqueSkeleton() {
  return (
    <main className="max-w-7xl mx-auto min-h-screen px-4 py-6 sm:py-10" aria-busy="true">
      <div className="mb-6 space-y-3 sm:mb-8">
        <div className="h-3 w-24 animate-pulse rounded bg-muted" />
        <div className="h-8 w-64 max-w-full animate-pulse rounded bg-muted" />
        <div className="h-4 w-36 animate-pulse rounded bg-muted" />
      </div>
      <div className="flex gap-6">
        <aside className="hidden w-56 shrink-0 lg:block">
          <div className="h-[34rem] animate-pulse rounded-2xl bg-muted/60" />
        </aside>
        <div className="min-w-0 flex-1">
          <div className="mb-6 grid grid-cols-2 gap-2 lg:hidden">
            {Array.from({ length: 4 }, (_, index) => (
              <div key={index} className="h-11 animate-pulse rounded-full bg-muted" />
            ))}
          </div>
          <div className="grid grid-cols-2 gap-3 sm:gap-6 xl:grid-cols-3">
            {Array.from({ length: 12 }, (_, index) => (
              <div key={index} className="overflow-hidden rounded-2xl border border-border/60">
                <div className="aspect-square animate-pulse bg-muted" />
                <div className="min-h-[10rem] space-y-2 p-3">
                  <div className="h-3 w-1/3 animate-pulse rounded bg-muted" />
                  <div className="h-8 animate-pulse rounded bg-muted" />
                  <div className="grid grid-cols-3 gap-1">
                    {Array.from({ length: 3 }, (_, optionIndex) => (
                      <div key={optionIndex} className="h-9 animate-pulse rounded-lg bg-muted" />
                    ))}
                  </div>
                  <div className="flex items-center justify-between pt-1">
                    <div className="h-5 w-1/3 animate-pulse rounded bg-muted" />
                    <div className="h-7 w-1/4 animate-pulse rounded bg-muted" />
                  </div>
                </div>
              </div>
            ))}
          </div>
        </div>
      </div>
    </main>
  );
}
