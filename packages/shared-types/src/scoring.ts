export enum AIServiceType {
  GOOGLE_VISION = "google_vision",
  AWS_REKOGNITION = "aws_rekognition",
  HIVE_MODERATION = "hive_moderation",
  MOBILENET_LOCAL = "mobilenet_local",
}

export interface ServiceScore {
  service: AIServiceType;
  confidence: number;
  label: string;
  raw_response: Record<string, unknown> | null;
  processing_time_ms: number;
  error: string | null;
  timestamp: string;
}

export interface AggregatedScore {
  id: string;
  report_id: string;
  final_confidence: number;
  final_decision: "approved" | "rejected" | "needs_review";
  service_scores: ServiceScore[];
  calculated_at: string;
  aggregation_method: "weighted_average" | "majority_vote" | "max_confidence";
}

export interface ValidationDetails {
  id: string;
  report_id: string;
  status: string;

  layer1_image_analysis: {
    passed: boolean;
    score: number;
    details: string | null;
    services_used: AIServiceType[];
    service_scores: ServiceScore[];
  };

  layer2_metadata_validation: {
    passed: boolean;
    score: number;
    details: string | null;
    coordinates_valid: boolean;
    timestamp_valid: boolean;
    device_info_valid: boolean;
  };

  layer3_user_reputation: {
    passed: boolean;
    score: number;
    details: string | null;
    user_reputation_score: number;
    reports_submitted: number;
    reports_accepted: number;
    reports_rejected: number;
  };

  layer4_cross_reference: {
    passed: boolean;
    score: number;
    details: string | null;
    nearby_reports: number;
    duplicates_found: number;
    weather_matched: boolean;
  };

  layer5_moderator_override: {
    passed: boolean | null;
    score: number | null;
    details: string | null;
    moderator_id: string | null;
    reviewed_at: string | null;
  };

  final_decision: "approved" | "rejected" | "needs_review";
  final_confidence: number;
  processed_at: string;
}
