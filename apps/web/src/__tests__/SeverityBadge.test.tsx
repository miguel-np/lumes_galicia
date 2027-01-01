import { render, screen } from "@testing-library/react";
import { describe, it, expect } from "vitest";
import SeverityBadge from "@/components/ui/SeverityBadge";

describe("SeverityBadge", () => {
  it("renders with bajo severity", () => {
    render(<SeverityBadge severity="bajo" />);
    const badge = screen.getByText("Baixo");
    expect(badge).toBeInTheDocument();
  });

  it("renders with moderado severity", () => {
    render(<SeverityBadge severity="moderado" />);
    expect(screen.getByText("Moderado")).toBeInTheDocument();
  });

  it("renders with alto severity", () => {
    render(<SeverityBadge severity="alto" />);
    expect(screen.getByText("Alto")).toBeInTheDocument();
  });

  it("renders with extremo severity", () => {
    render(<SeverityBadge severity="extremo" />);
    expect(screen.getByText("Extremo")).toBeInTheDocument();
  });

  it("renders with critico severity", () => {
    render(<SeverityBadge severity="critico" />);
    expect(screen.getByText("Crítico")).toBeInTheDocument();
  });

  it("does not render label when showLabel is false", () => {
    const { container } = render(
      <SeverityBadge severity="alto" showLabel={false} />,
    );
    expect(container.querySelector("span")).not.toHaveTextContent("Alto");
  });

  it("applies size-based class when size is provided", () => {
    const { container } = render(<SeverityBadge severity="bajo" size="lg" />);
    const badge = container.firstChild as HTMLElement;
    expect(badge.className).toMatch(/text-base/);
  });
});
