const API_BASE = process.env.NEXT_PUBLIC_API_URL || "http://localhost:8080";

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

export interface FireReport {
  id: string;
  latitude: number;
  longitude: number;
  severity: "bajo" | "moderado" | "alto" | "extremo" | "critico";
  status: "pendiente" | "verificado" | "rechazado" | "atendido";
  description: string;
  photoUrl: string | null;
  thumbnailUrl: string | null;
  reporterName: string | null;
  createdAt: string;
  updatedAt: string;
  municipality: string;
  province: string;
  addressDescription: string | null;
}

export interface FireReportPaginated {
  items: FireReport[];
  total: number;
  page: number;
  limit: number;
  totalPages: number;
}

export interface FireReportFilters {
  page?: number;
  limit?: number;
  severity?: string;
  status?: string;
  municipality?: string;
  province?: string;
  startDate?: string;
  endDate?: string;
  sortBy?: string;
  sortOrder?: "asc" | "desc";
}

export interface ModerationItem {
  id: string;
  reportId: string;
  photoUrl: string;
  thumbnailUrl: string;
  status: "pendiente" | "en_revision" | "aprobado" | "rechazado";
  validationResults: ValidationResults;
  report: FireReport;
  moderatorId: string | null;
  reviewedAt: string | null;
  notes: string | null;
  createdAt: string;
}

export interface ValidationResults {
  exifAnalysis: ExifAnalysis | null;
  perceptualHash: PerceptualHashResult | null;
  aiScores: AiScore[];
  overallScore: number;
}

export interface ExifAnalysis {
  hasExif: boolean;
  isEdited: boolean;
  deviceInfo: string | null;
  dateTaken: string | null;
  anomalies: string[];
  score: number;
}

export interface PerceptualHashResult {
  isDuplicate: boolean;
  similarImageIds: string[];
  hashDistance: number | null;
  score: number;
}

export interface AiScore {
  service: string;
  label: string;
  confidence: number;
  details: Record<string, unknown>;
}

export interface MunicipalityRisk {
  municipalityId: string;
  name: string;
  province: string;
  riskLevel: "bajo" | "moderado" | "alto" | "extremo" | "critico";
  activeFires: number;
  fireDensity: number;
  coordinates: [number, number][];
}

export interface SubmitReportPayload {
  latitude: number;
  longitude: number;
  description: string;
  photo: File;
  reporterName?: string;
  reporterEmail?: string;
  reporterPhone?: string;
}

export interface SubmitReportResponse {
  id: string;
  status: string;
  message: string;
}

export const api = {
  async submitReport(
    payload: Omit<SubmitReportPayload, "photo"> & { photo: File }
  ): Promise<SubmitReportResponse> {
    const url = `${API_BASE}/api/reports`;
    const formData = new FormData();
    formData.append("latitude", String(payload.latitude));
    formData.append("longitude", String(payload.longitude));
    formData.append("description", payload.description);
    formData.append("photo", payload.photo);
    if (payload.reporterName) formData.append("reporterName", payload.reporterName);
    if (payload.reporterEmail) formData.append("reporterEmail", payload.reporterEmail);
    if (payload.reporterPhone) formData.append("reporterPhone", payload.reporterPhone);

    const token = localStorage.getItem("access_token");
    const headers: Record<string, string> = {};
    if (token) headers["Authorization"] = `Bearer ${token}`;

    const response = await fetch(url, {
      method: "POST",
      headers,
      body: formData,
    });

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
    return fetchApi<FireReport>(`/reports/${reportId}`);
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
    return fetchApi(`/moderation${qs ? `?${qs}` : ""}`);
  },

  async submitReview(
    moderationId: string,
    decision: "aprobado" | "rechazado",
    notes?: string
  ): Promise<ModerationItem> {
    return fetchApi<ModerationItem>(`/moderation/${moderationId}/review`, {
      method: "POST",
      body: JSON.stringify({ decision, notes }),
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
    return fetchApi(`/incidents${qs ? `?${qs}` : ""}`);
  },

  async getMunicipalityRisks(): Promise<MunicipalityRisk[]> {
    return fetchApi<MunicipalityRisk[]>("/municipalities/risks");
  },
};
