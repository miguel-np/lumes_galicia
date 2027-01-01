export const severityLevels = ["low", "medium", "high", "critical"] as const;
export type SeverityLevel = (typeof severityLevels)[number];

export const validationStatuses = ["pending", "validated", "rejected"] as const;
export type ValidationStatus = (typeof validationStatuses)[number];

export interface Coordinates {
  lat: number;
  lng: number;
}

export interface DeviceInfo {
  device_id: string;
  platform: string;
  os_version: string;
  app_version: string;
  model: string;
  manufacturer: string;
}

export interface CitizenReport {
  id: string;
  user_id: string;
  title: string;
  description: string;
  severity: SeverityLevel;
  status: ValidationStatus;
  coordinates: Coordinates;
  address: string;
  municipality: string;
  province: string;
  images: string[];
  device_info: DeviceInfo | null;
  weather_conditions: string | null;
  created_at: string;
  updated_at: string;
  validated_at: string | null;
  published_at: string | null;
  moderator_id: string | null;
  moderator_notes: string | null;
  ai_confidence_score: number | null;
  ai_service_type: string | null;
  duplicate_of: string | null;
  is_anonymous: boolean;
  contact_email: string | null;
  contact_phone: string | null;
}

export interface CreateReportDTO {
  title: string;
  description: string;
  severity: SeverityLevel;
  coordinates: Coordinates;
  address: string;
  municipality: string;
  province: string;
  images: string[];
  device_info?: DeviceInfo;
  weather_conditions?: string;
  is_anonymous: boolean;
  contact_email?: string;
  contact_phone?: string;
}

/** Public status exposes only validated reports, never moderation evidence. */
export interface ReportStatusResponse {
  id: string;
  status: "validated";
  severity: SeverityLevel;
  municipality: string;
  province: string;
  location_source: string | null;
  created_at: string;
  updated_at: string;
}
