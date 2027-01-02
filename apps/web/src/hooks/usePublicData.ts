"use client";
import { useEffect, useState } from "react";

// Separate request identities prevent a previous location's weather from
// appearing while the next selection loads.
export function usePublicData<T>(
  load: (signal: AbortSignal) => Promise<T>,
  interval?: number
) {
  const [result, setResult] = useState<{ load: typeof load; data: T | null }>();
  useEffect(() => {
    let request: AbortController;
    const refresh = () => {
      request?.abort();
      request = new AbortController();
      const signal = request.signal;
      void load(signal)
        .then((data) => {
          if (!signal.aborted) setResult({ load, data });
        })
        .catch(() => {
          if (!signal.aborted) setResult({ load, data: null });
        });
    };
    const timer = setTimeout(refresh, 0);
    const poll = interval ? setInterval(refresh, interval) : undefined;
    return () => {
      clearTimeout(timer);
      clearInterval(poll);
      request?.abort();
    };
  }, [load, interval]);
  return result?.load === load ? result.data : undefined;
}
