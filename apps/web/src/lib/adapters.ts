import type {
  CitizenReport,
  SeverityLevel,
  ValidationStatus,
  ModerationStatus,
  ModerationQueueItem,
  MunicipalityRisk as SharedMunicipalityRisk,
  LegacyMunicipalRiskLevel,
  FireIncident,
  Coordinates,
  PaginatedResponse,
  PaginationMeta,
  ApiResponse,
} from "@lume-galicia/shared-types";

export type {
  SeverityLevel,
  ValidationStatus,
  ModerationStatus,
  ModerationQueueItem,
  FireIncident,
  Coordinates,
  PaginatedResponse,
  PaginationMeta,
  ApiResponse,
};

export interface FireReport {
  id: string;
  latitude: number;
  longitude: number;
  severity: SeverityLevel;
  status: ValidationStatus;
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
  severity?: SeverityLevel;
  status?: "validated";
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
  status: ModerationStatus;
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
  riskLevel: LegacyMunicipalRiskLevel;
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

export function adaptCitizenReportToFireReport(
  report: CitizenReport
): FireReport {
  return {
    id: report.id,
    latitude: report.coordinates.lat,
    longitude: report.coordinates.lng,
    severity: report.severity,
    status: report.status,
    description: report.description,
    photoUrl: report.images[0] ?? null,
    thumbnailUrl: report.images[0] ?? null,
    reporterName: null,
    createdAt: report.created_at,
    updatedAt: report.updated_at,
    municipality: report.municipality,
    province: report.province,
    addressDescription: report.address ?? null,
  };
}

export function adaptModerationItem(
  item: ModerationQueueItem & { latitude: number; longitude: number; description: string; municipality: string; province: string; updated_at: string; address?: string; validationResults?: ValidationResults; notes?: string | null }
): ModerationItem {
  const severity = item.report_severity;
  const report: FireReport = {
    id: item.report_id,
    latitude: item.latitude,
    longitude: item.longitude,
    severity,
    status: "pending",
    description: item.description ?? "",
    photoUrl: item.report_images[0] ?? null,
    thumbnailUrl: item.report_images[0] ?? null,
    reporterName: null,
    createdAt: item.submitted_at,
    updatedAt: item.updated_at,
    municipality: item.municipality ?? "",
    province: item.province ?? "",
    addressDescription: item.address ?? null,
  };

  return {
    id: item.id,
    reportId: item.report_id,
    photoUrl: item.report_images[0] ?? "",
    thumbnailUrl: item.report_images[0] ?? "",
    status: item.status,
    validationResults: item.validationResults ?? {
      exifAnalysis: null,
      perceptualHash: null,
      aiScores: [],
      overallScore: item.ai_confidence_score ?? 0,
    },
    report,
    moderatorId: item.assigned_to ?? null,
    reviewedAt: null,
    notes: item.notes ?? null,
    createdAt: item.submitted_at,
  };
}

export function adaptMunicipalityRisk(
  risk: SharedMunicipalityRisk
): MunicipalityRisk {
  const { sw, ne } = risk.bounding_box;
  const polygonCoords: [number, number][] = [
    [sw.lat, sw.lng],
    [sw.lat, ne.lng],
    [ne.lat, ne.lng],
    [ne.lat, sw.lng],
    [sw.lat, sw.lng],
  ];

  return {
    municipalityId: risk.id,
    name: risk.municipality_name,
    province: risk.province,
    riskLevel: risk.risk_level,
    activeFires: risk.active_incidents,
    fireDensity: risk.historical_data.incidents_last_30_days / 30,
    coordinates: polygonCoords,
  };
}
