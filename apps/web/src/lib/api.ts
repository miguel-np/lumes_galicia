import { z } from "zod";
import { severityLevels, type ReportStatusResponse } from "@lume-galicia/shared-types";
import { readSessionState } from "./session-state";
import type {
  FireReport,
  FireReportPaginated,
  FireReportFilters,
  ModerationItem,
  SubmitReportPayload,
  SubmitReportResponse,
} from "./adapters";

export type {
  FireReport,
  FireReportPaginated,
  FireReportFilters,
  ModerationItem,
  SubmitReportPayload,
  SubmitReportResponse,
};

const API_BASE = process.env.NEXT_PUBLIC_API_URL || "http://localhost:8000";

export class ApiError extends Error {
  status: number;
  data: unknown;

  constructor(message: string, status: number, data?: unknown) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.data = data;
  }
}

type AuthMode = "none" | "required" | "optional";

async function getAuthHeaders(mode: AuthMode): Promise<Record<string, string>> {
  const headers: Record<string, string> = { "Content-Type": "application/json" };
  // Clear a legacy browser token without reading or using it. Storage may be
  // disabled, which must not stop public or authenticated calls.
  try { if (typeof window !== "undefined") window.localStorage.removeItem("access_token"); } catch { /* no persistent token needed */ }
  if (mode === "none") return headers;
  let raw: unknown;
  try {
    const response = await fetch("/api/auth/session", { credentials: "same-origin", cache: "no-store", redirect: "error" });
    if (!response.ok) throw new Error("Session unavailable");
    raw = await response.json();
    if (raw !== null && typeof raw !== "object") throw new Error("Invalid session");
  } catch {
    throw new ApiError("Non se puido comprobar a sesión. Revisa a conexión.", 0);
  }
  const state = readSessionState(raw);
  if (state.kind === "active") return { ...headers, Authorization: `Bearer ${state.accessToken}` };
  if (state.kind === "expired" || mode === "required") {
    throw new ApiError("A sesión caducou. Volve iniciar sesión.", 401);
  }
  return headers;
}

async function fetchApi<T>(endpoint: string, options: RequestInit = {}, auth: AuthMode = "none"): Promise<T> {
  const headers = await getAuthHeaders(auth);
  try {
    const response = await fetch(`${API_BASE}/api${endpoint}`, {
      ...options,
      headers: { ...headers, ...options.headers },
      credentials: "omit",
      cache: "no-store",
      redirect: "error",
    });
    if (!response.ok) {
      const errorData = await response.json().catch(() => null);
      const message = response.status === 401 ? "A sesión caducou. Volve iniciar sesión."
        : response.status === 429 ? "Demasiadas solicitudes. Agarda antes de repetir."
        : `Non se puido completar a solicitude (${response.status}).`;
      throw new ApiError(message, response.status, errorData);
    }
    if (response.status === 204) return undefined as T;
    return await response.json() as T;
  } catch (error) {
    if (error instanceof ApiError) throw error;
    if (options.signal?.aborted) throw error;
    // A failed response does not imply the server did not commit a mutation.
    // Never replay it here; the user may check state before trying again.
    throw new ApiError("Non se puido confirmar a resposta. Revisa a conexión.", 0);
  }
}

const reportDate = z.string().refine((value) => Number.isFinite(Date.parse(value)));
const canonicalReportList = z.object({
  items: z.array(z.object({
    id: z.uuid(),
    latitude: z.number().min(-90).max(90).refine((value) => Math.abs(value * 100 - Math.round(value * 100)) < 1e-8),
    longitude: z.number().min(-180).max(180).refine((value) => Math.abs(value * 100 - Math.round(value * 100)) < 1e-8),
    locationApproximate: z.literal(true),
    locationGridDegrees: z.literal(0.01),
    severity: z.enum(severityLevels),
    status: z.literal("validated"),
    description: z.string(),
    photoUrl: z.string().nullable(),
    thumbnailUrl: z.string().nullable(),
    reporterName: z.null(),
    createdAt: reportDate,
    updatedAt: reportDate,
    municipality: z.string(),
    province: z.string(),
    addressDescription: z.null(),
  })),
  total: z.number().int().nonnegative(),
  page: z.number().int().positive(),
  limit: z.number().int().positive(),
  totalPages: z.number().int().nonnegative(),
});

const canonicalReportStatus = z.object({
  id: z.uuid(),
  status: z.literal("validated"),
  severity: z.enum(severityLevels),
  municipality: z.string(),
  province: z.string(),
  location_source: z.string().nullable(),
  created_at: reportDate,
  updated_at: reportDate,
});

export const api = {
  async submitReport(
    payload: SubmitReportPayload
  ): Promise<SubmitReportResponse> {
    const photo = payload.photo;
    if (photo && photo.size > 10 * 1024 * 1024) {
      throw new ApiError("A foto supera o tamaño permitido.", 413);
    }
    const photoBase64 = photo ? await new Promise<string>((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => {
        const result = reader.result as string;
        resolve(result.split(",")[1] ?? result);
      };
      reader.onerror = reject;
      reader.readAsDataURL(photo);
    }) : undefined;

    const body = JSON.stringify({
      latitude: payload.latitude,
      longitude: payload.longitude,
      severity: payload.severity,
      description: payload.description,
      photo_base64: photoBase64,
    });

    return fetchApi<SubmitReportResponse>("/reports", { method: "POST", body }, "optional");
  },

  async getReportStatus(reportId: string): Promise<ReportStatusResponse> {
    const data = await fetchApi<unknown>(`/reports/${encodeURIComponent(reportId)}/status`);
    const parsed = canonicalReportStatus.safeParse(data);
    if (!parsed.success) throw new ApiError("Non se puido interpretar o estado público do aviso.", 502);
    return parsed.data;
  },

  async getModerationQueue(params?: {
    page?: number;
    limit?: number;
    status?: string;
  }): Promise<{ items: ModerationItem[]; total: number; page: number; limit: number }> {
    const searchParams = new URLSearchParams();
    if (params?.page) searchParams.set("page", String(params.page));
    if (params?.limit) searchParams.set("limit", String(params.limit));
    if (params?.status) searchParams.set("status", params.status);
    const qs = searchParams.toString();
    return fetchApi(`/moderator/queue${qs ? `?${qs}` : ""}`, {}, "required");
  },

  async submitReview(
    moderationId: string,
    action: "approve" | "reject",
    notes?: string
  ): Promise<ModerationItem> {
    return fetchApi<ModerationItem>(`/moderator/queue/${moderationId}/review`, {
      method: "POST",
      body: JSON.stringify({ action, notes }),
    }, "required");
  },

  async getFireIncidents(filters?: FireReportFilters, signal?: AbortSignal): Promise<FireReportPaginated> {
    const searchParams = new URLSearchParams({ contract: "2" });
    if (filters?.page) searchParams.set("page", String(filters.page));
    if (filters?.limit) searchParams.set("limit", String(filters.limit));
    if (filters?.severity) searchParams.set("severity", filters.severity);
    if (filters?.status) searchParams.set("status", filters.status);
    if (filters?.municipality) searchParams.set("municipality", filters.municipality);
    if (filters?.province) searchParams.set("province", filters.province);
    if (filters?.startDate) searchParams.set("startDate", filters.startDate);
    if (filters?.endDate) searchParams.set("endDate", filters.endDate);
    if (filters?.sortBy) searchParams.set("sortBy", filters.sortBy);
    if (filters?.sortOrder) searchParams.set("sortOrder", filters.sortOrder);
    const qs = searchParams.toString();
    const data = await fetchApi<unknown>(`/reports?${qs}`, { signal });
    const parsed = canonicalReportList.safeParse(data);
    if (!parsed.success) throw new ApiError("Non se puideron interpretar os avisos. Actualiza a páxina ou téntao máis tarde.", 502);
    return parsed.data;
  },

  async register(payload: { email: string; password: string }): Promise<{ id: string; email: string; message: string }> {
    return fetchApi<{ id: string; email: string; message: string }>("/auth/register", {
      method: "POST",
      body: JSON.stringify(payload),
    });
  },

  async getUserStats(userId: string): Promise<{ totalReports: number; validatedReports: number; rejectedReports: number; reputationScore: number; reputationActive: boolean }> {
    return fetchApi(`/users/${encodeURIComponent(userId)}/stats`, {}, "required");
  },

};
