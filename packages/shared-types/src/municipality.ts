import { SeverityLevel, Coordinates, ValidationStatus } from "./report";

// Historical internal data, not a verified official IRDI representation.
export type LegacyMunicipalRiskLevel = "bajo" | "moderado" | "alto" | "muy_alto" | "critico";

export interface MunicipalityRisk {
  id: string;
  municipality_name: string;
  province: string;
  irdi_score: number;
  risk_level: LegacyMunicipalRiskLevel;
  total_reports: number;
  active_incidents: number;
  last_incident_at: string | null;
  updated_at: string;
  coordinates: Coordinates;
  bounding_box: {
    sw: Coordinates;
    ne: Coordinates;
  };
  historical_data: {
    incidents_last_30_days: number;
    incidents_last_90_days: number;
    incidents_last_year: number;
  };
}

export interface FireIncident {
  id: string;
  title: string;
  description: string;
  severity: SeverityLevel;
  status: ValidationStatus;
  coordinates: Coordinates;
  municipality: string;
  province: string;
  reported_at: string;
  confirmed_at: string | null;
  contained_at: string | null;
  extinguished_at: string | null;
  burned_area_hectares: number | null;
  source: "citizen_report" | "satellite" | "emergency_services" | "other";
  images: string[];
  perimeter_coordinates: Coordinates[];
  weather: {
    temperature_celsius: number;
    humidity_percent: number;
    wind_speed_kmh: number;
    wind_direction: string;
  } | null;
}

export interface MapFilter {
  date_from: string | null;
  date_to: string | null;
  severity: SeverityLevel[];
  status: ValidationStatus[];
  municipality: string[];
  province: string[];
  only_active: boolean;
  risk_min: number | null;
  risk_max: number | null;
}
