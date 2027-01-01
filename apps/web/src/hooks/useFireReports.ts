"use client";

import { useState, useEffect, useCallback, useRef } from "react";
import { api } from "@/lib/api";
import type { FireReport, FireReportFilters } from "@/lib/adapters";

interface UseFireReportsOptions {
  page?: number;
  limit?: number;
  severity?: FireReportFilters["severity"];
  status?: FireReportFilters["status"];
  municipality?: string;
  province?: string;
  startDate?: string;
  endDate?: string;
  pollInterval?: number;
  enabled?: boolean;
}

interface UseFireReportsReturn {
  reports: FireReport[];
  total: number;
  totalPages: number;
  page: number;
  loading: boolean;
  error: string | null;
  setPage: (page: number) => void;
  refetch: () => Promise<void>;
}

export function useFireReports(
  options: UseFireReportsOptions = {}
): UseFireReportsReturn {
  const {
    page: initialPage = 1,
    limit = 50,
    severity,
    status,
    municipality,
    province,
    startDate,
    endDate,
    pollInterval = 60000,
    enabled = true,
  } = options;

  const [reports, setReports] = useState<FireReport[]>([]);
  const [total, setTotal] = useState(0);
  const [totalPages, setTotalPages] = useState(0);
  const [page, setPage] = useState(initialPage);
  const [isFetching, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [completedKey, setCompletedKey] = useState<string | null>(null);
  const queryKey = JSON.stringify([page, limit, severity, status, municipality, province, startDate, endDate]);
  const hasCurrentResult = completedKey === queryKey;
  const abortRef = useRef<AbortController | null>(null);

  const fetchReports = useCallback(async () => {
    if (!enabled) return;

    if (abortRef.current) {
      abortRef.current.abort();
    }
    const controller = new AbortController();
    abortRef.current = controller;

    setLoading(true);
    setError(null);

    try {
      const data = await api.getFireIncidents({
        page,
        limit,
        severity: severity || undefined,
        status: status || undefined,
        municipality: municipality || undefined,
        province: province || undefined,
        startDate: startDate || undefined,
        endDate: endDate || undefined,
      }, controller.signal);
      if (controller.signal.aborted) return;
      setReports(data.items);
      setTotal(data.total);
      setTotalPages(data.totalPages);
      setCompletedKey(queryKey);
    } catch (err) {
      if (controller.signal.aborted) return;
      const message =
        err instanceof Error ? err.message : "Erro ao cargar os datos";
      setError(message);
      setCompletedKey(queryKey);
    } finally {
      if (!controller.signal.aborted) setLoading(false);
    }
  }, [page, limit, severity, status, municipality, province, startDate, endDate, enabled, queryKey]);

  useEffect(() => {
    // Defer network work outside the render/effect commit and cancel stale results.
    const timer = setTimeout(() => void fetchReports(), 0);
    return () => {
      clearTimeout(timer);
      abortRef.current?.abort();
    };
  }, [fetchReports]);

  useEffect(() => {
    if (!pollInterval || !enabled) return;

    const interval = setInterval(fetchReports, pollInterval);
    return () => clearInterval(interval);
  }, [fetchReports, pollInterval, enabled]);

  return {
    reports: hasCurrentResult ? reports : [],
    total: hasCurrentResult ? total : 0,
    totalPages: hasCurrentResult ? totalPages : 0,
    page,
    loading: enabled && (isFetching || !hasCurrentResult),
    error: hasCurrentResult ? error : null,
    setPage,
    refetch: fetchReports,
  };
}
