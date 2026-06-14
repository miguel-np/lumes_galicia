import type {
  FireReport,
  FireReportPaginated,
  FireReportFilters,
  ModerationItem,
  MunicipalityRisk,
  SubmitReportPayload,
  SubmitReportResponse,
} from "./adapters";

export type {
  FireReport,
  FireReportPaginated,
  FireReportFilters,
  ModerationItem,
  MunicipalityRisk,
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

async function getAuthHeaders(): Promise<Record<string, string>> {
  if (typeof window === "undefined") {
    return { "Content-Type": "application/json" };
  }

  const token = localStorage.getItem("access_token");
  if (!token) {
    const session = await fetch("/api/auth/session").then((r) => r.json());
    if (session?.accessToken) {
      localStorage.setItem("access_token", session.accessToken as string);
      return {
        "Content-Type": "application/json",
        Authorization: `Bearer ${session.accessToken}`,
      };
    }
    return { "Content-Type": "application/json" };
  }
  return {
    "Content-Type": "application/json",
    Authorization: `Bearer ${token}`,
  };
}

async function fetchApi<T>(
  endpoint: string,
  options: RequestInit = {},
  retries = 2
): Promise<T> {
  const url = `${API_BASE}/api${endpoint}`;
  const headers = await getAuthHeaders();
  const mergedHeaders = { ...headers, ...options.headers };

  for (let attempt = 0; attempt <= retries; attempt++) {
    try {
      const response = await fetch(url, {
        ...options,
        headers: mergedHeaders,
      });

      if (response.status === 401 && attempt < retries) {
        localStorage.removeItem("access_token");
        await fetch("/api/auth/session").then((r) => r.json());
        continue;
      }

      if (!response.ok) {
        const errorData = await response.json().catch(() => null);
        throw new ApiError(
          (errorData as { message?: string })?.message ||
            `Request failed with status ${response.status}`,
          response.status,
          errorData
        );
      }

      if (response.status === 204) {
        return undefined as T;
      }

      return (await response.json()) as T;
    } catch (error) {
      if (error instanceof ApiError) throw error;
      if (attempt === retries) {
        throw new ApiError(
          error instanceof Error ? error.message : "Network error",
          0
        );
      }
      await new Promise((resolve) =>
        setTimeout(resolve, 1000 * Math.pow(2, attempt))
      );
    }
  }

  throw new ApiError("Max retries exceeded", 0);
}

export const api = {
  async submitReport(
    payload: Omit<SubmitReportPayload, "photo"> & { photo: File }
  ): Promise<SubmitReportResponse> {
    const url = `${API_BASE}/api/reports`;

    const photoBase64 = await new Promise<string>((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => {
        const result = reader.result as string;
        resolve(result.split(",")[1] ?? result);
      };
      reader.onerror = reject;
      reader.readAsDataURL(payload.photo);
    });

    const body = JSON.stringify({
      latitude: payload.latitude,
      longitude: payload.longitude,
      phone_hash: payload.reporterPhone ?? "anonymous",
      severity: payload.reporterPhone ? undefined : "low",
      description: payload.description,
      photo_base64: photoBase64,
    });

    const token = localStorage.getItem("access_token");
    const headers: Record<string, string> = { "Content-Type": "application/json" };
    if (token) headers["Authorization"] = `Bearer ${token}`;

    const response = await fetch(url, { method: "POST", headers, body });

    if (!response.ok) {
      const errorData = await response.json().catch(() => null);
      throw new ApiError(
        (errorData as { message?: string })?.message || "Failed to submit report",
        response.status,
        errorData
      );
    }

    return response.json();
  },

  async getReportStatus(reportId: string): Promise<FireReport> {
    return fetchApi<FireReport>(`/reports/${reportId}/status`);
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
    return fetchApi(`/moderator/queue${qs ? `?${qs}` : ""}`);
  },

  async submitReview(
    moderationId: string,
    action: "approve" | "reject",
    notes?: string
  ): Promise<ModerationItem> {
    return fetchApi<ModerationItem>(`/moderator/queue/${moderationId}/review`, {
      method: "POST",
      body: JSON.stringify({ action, notes }),
    });
  },

  async getFireIncidents(filters?: FireReportFilters): Promise<FireReportPaginated> {
    const searchParams = new URLSearchParams();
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
    return fetchApi(`/reports${qs ? `?${qs}` : ""}`);
  },

  async register(payload: { email: string; password: string }): Promise<{ id: string; email: string; message: string }> {
    return fetchApi<{ id: string; email: string; message: string }>("/auth/register", {
      method: "POST",
      body: JSON.stringify(payload),
    });
  },

  async getUserStats(userId: string): Promise<{ totalReports: number; validatedReports: number; rejectedReports: number; reputationScore: number }> {
    return fetchApi(`/users/${userId}/stats`);
  },

  async getMunicipalityRisks(): Promise<MunicipalityRisk[]> {
    return fetchApi<MunicipalityRisk[]>("/municipalities/risks");
  },
};
