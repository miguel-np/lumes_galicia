import LoadingSpinner from '@/components/ui/LoadingSpinner';

export function SkeletonCard() {
  return (
    <div className="flex animate-pulse gap-4 rounded-xl border border-gray-800 bg-gray-900/80 p-4">
      <div className="h-24 w-32 shrink-0 rounded-lg bg-gray-800" />
      <div className="flex flex-1 flex-col gap-2">
        <div className="h-4 w-3/4 rounded-sm bg-gray-800" />
        <div className="h-3 w-1/2 rounded-sm bg-gray-800" />
        <div className="h-3 w-full rounded-sm bg-gray-800" />
      </div>
    </div>
  );
}

export function SkeletonList({ count = 3 }: { count?: number }) {
  return (
    <div className="flex flex-col gap-3" role="status" aria-label="Cargando">
      {Array.from({ length: count }, (_, i) => (
        <SkeletonCard key={i} />
      ))}
    </div>
  );
}

export function SkeletonMap() {
  return (
    <div className="flex h-full w-full items-center justify-center bg-gray-900 animate-pulse" role="status" aria-label="Cargando mapa">
      <div className="flex flex-col items-center gap-3">
        <LoadingSpinner size="lg" />
        <p className="text-sm text-gray-500">Cargando mapa...</p>
      </div>
    </div>
  );
}

export { LoadingSpinner };
