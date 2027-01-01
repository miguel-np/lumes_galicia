"use client";

import { useState, useEffect, useCallback, useRef } from "react";
import { api } from "@/lib/api";
import type { ModerationItem } from "@/lib/adapters";

interface UseModerationQueueOptions {
  status?: string;
  limit?: number;
  pollInterval?: number;
}

interface UseModerationQueueReturn {
  items: ModerationItem[];
  currentIndex: number;
  currentItem: ModerationItem | null;
  total: number;
  loading: boolean;
  error: string | null;
  actionLoading: boolean;
  approve: (id: string, notes?: string) => Promise<void>;
  reject: (id: string, notes?: string) => Promise<void>;
  skip: () => void;
  refresh: () => Promise<void>;
  stats: {
    pending: number;
    approved: number;
    rejected: number;
    total: number;
  };
}

export function useModerationQueue(
  options: UseModerationQueueOptions = {}
): UseModerationQueueReturn {
  const { status = "pendiente", limit = 20, pollInterval = 30000 } = options;

  const [items, setItems] = useState<ModerationItem[]>([]);
  const [currentIndex, setCurrentIndex] = useState(0);
  const [total, setTotal] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [actionLoading, setActionLoading] = useState(false);
  const [stats, setStats] = useState({
    pending: 0,
    approved: 0,
    rejected: 0,
    total: 0,
  });
  const intervalRef = useRef<NodeJS.Timeout | null>(null);

  const fetchQueue = useCallback(async () => {
    try {
      const data = await api.getModerationQueue({ limit, status });
      setError(null);

      setItems(data.items);
      setTotal(data.total);
      setCurrentIndex(0);

      const allData = await api.getModerationQueue({ limit: 1, status: "" });
      const approvedData = await api.getModerationQueue({
        limit: 1,
        status: "aprobado",
      });
      const rejectedData = await api.getModerationQueue({
        limit: 1,
        status: "rechazado",
      });

      setStats({
        pending: status === "pendiente" ? data.total : Math.max(0, allData.total - approvedData.total - rejectedData.total),
        approved: approvedData.total,
        rejected: rejectedData.total,
        total: allData.total,
      });
    } catch (err) {
      setError(
        err instanceof Error ? err.message : "Erro ao cargar a cola de moderación"
      );
    } finally {
      setLoading(false);
    }
  }, [status, limit]);

  useEffect(() => {
    const timer = setTimeout(() => void fetchQueue(), 0);
    return () => clearTimeout(timer);
  }, [fetchQueue]);

  useEffect(() => {
    intervalRef.current = setInterval(fetchQueue, pollInterval);
    return () => {
      if (intervalRef.current) clearInterval(intervalRef.current);
    };
  }, [fetchQueue, pollInterval]);

  const approve = useCallback(
    async (id: string, notes?: string) => {
      setActionLoading(true);
      try {
        await api.submitReview(id, "approve", notes);
        setItems((prev) => prev.filter((item) => item.id !== id));
        setTotal((prev) => prev - 1);
        if (currentIndex >= items.length - 1) {
          setCurrentIndex(0);
        }
      } catch (err) {
        throw err instanceof Error
          ? err
          : new Error("Erro ao aprobar o reporte");
      } finally {
        setActionLoading(false);
      }
    },
    [currentIndex, items.length]
  );

  const reject = useCallback(
    async (id: string, notes?: string) => {
      setActionLoading(true);
      try {
        await api.submitReview(id, "reject", notes);
        setItems((prev) => prev.filter((item) => item.id !== id));
        setTotal((prev) => prev - 1);
        if (currentIndex >= items.length - 1) {
          setCurrentIndex(0);
        }
      } catch (err) {
        throw err instanceof Error
          ? err
          : new Error("Erro ao rexeitar o reporte");
      } finally {
        setActionLoading(false);
      }
    },
    [currentIndex, items.length]
  );

  const skip = useCallback(() => {
    if (currentIndex < items.length - 1) {
      setCurrentIndex((prev) => prev + 1);
    }
  }, [currentIndex, items.length]);

  return {
    items,
    currentIndex,
    currentItem: items[currentIndex] || null,
    total,
    loading,
    error,
    actionLoading,
    approve,
    reject,
    skip,
    refresh: fetchQueue,
    stats,
  };
}
