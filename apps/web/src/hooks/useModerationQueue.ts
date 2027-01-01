"use client";

import { useState, useEffect, useCallback, useRef } from "react";
import { moderationApi, type ModerationQueue, type ModerationStatusFilter } from "@/lib/moderation-api";

const emptyQueue: ModerationQueue = { items: [], counts: {}, total: 0 };

export function useModerationQueue(token: string, filter: ModerationStatusFilter) {
  const [queue, setQueue] = useState<ModerationQueue>(emptyQueue);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const activeRequest = useRef<AbortController | null>(null);

  const refresh = useCallback(async () => {
    activeRequest.current?.abort();
    const controller = new AbortController();
    activeRequest.current = controller;
    try {
      const next = await moderationApi.queue(token, filter, controller.signal);
      if (!controller.signal.aborted) { setQueue(next); setError(null); }
    } catch (error) {
      if (!controller.signal.aborted) {
        setQueue(emptyQueue);
        setError(error instanceof Error ? error.message : "Erro ao cargar a cola de moderación.");
      }
    } finally {
      if (!controller.signal.aborted) setLoading(false);
    }
  }, [token, filter]);

  useEffect(() => {
    const start = setTimeout(() => { setQueue(emptyQueue); setLoading(true); void refresh(); }, 0);
    const interval = setInterval(() => void refresh(), 30000);
    return () => { clearTimeout(start); clearInterval(interval); activeRequest.current?.abort(); };
  }, [refresh]);

  return { queue, loading, error, refresh };
}
