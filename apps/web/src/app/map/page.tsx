import Explorer from "@/components/map/Explorer";

export default async function MapPage({
  searchParams,
}: {
  searchParams: Promise<{ report?: string | string[] }>;
}) {
  const { report } = await searchParams;
  return <Explorer reportsPage showReport={report === "true"} />;
}
