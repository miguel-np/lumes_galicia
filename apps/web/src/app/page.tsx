import { Suspense } from "react";
import Explorer from "@/components/map/Explorer";
export default function HomePage() {
  return (
    <Suspense>
      <Explorer />
    </Suspense>
  );
}
