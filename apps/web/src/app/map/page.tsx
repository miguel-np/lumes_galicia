import { Suspense } from "react";
import Explorer from "@/components/map/Explorer";
export default function MapPage() {
  return (
    <Suspense>
      <Explorer reportsPage />
    </Suspense>
  );
}
