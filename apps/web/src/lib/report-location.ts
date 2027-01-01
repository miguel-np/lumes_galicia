export interface ReportLocation {
  latitude: number;
  longitude: number;
}

// Match the API's explicitly supported bounding ranges. This is not a
// municipality or forest boundary check and must not imply official location.
export function parseReportLocation(latitude: string, longitude: string): ReportLocation | null {
  if (!latitude.trim() || !longitude.trim()) return null;
  const lat = Number(latitude);
  const lng = Number(longitude);
  if (!Number.isFinite(lat) || !Number.isFinite(lng) || lat < 41 || lat > 44 || lng < -9.5 || lng > -6.5) {
    return null;
  }
  return { latitude: lat, longitude: lng };
}
