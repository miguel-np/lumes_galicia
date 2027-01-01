import { render, screen } from "@testing-library/react";
import { describe, it, expect } from "vitest";
import SeverityBadge from "@/components/ui/SeverityBadge";

describe("SeverityBadge", () => {
  it("renders with low severity", () => {
    render(<SeverityBadge severity="low" />);
    const badge = screen.getByText("Baixo");
    expect(badge).toBeInTheDocument();
  });

  it("renders with medium severity", () => {
    render(<SeverityBadge severity="medium" />);
    expect(screen.getByText("Moderado")).toBeInTheDocument();
  });

  it("renders with high severity", () => {
    render(<SeverityBadge severity="high" />);
    expect(screen.getByText("Alto")).toBeInTheDocument();
  });

  it("renders with critical severity", () => {
    render(<SeverityBadge severity="critical" />);
    expect(screen.getByText("Crítico")).toBeInTheDocument();
  });

  it("does not render label when showLabel is false", () => {
    const { container } = render(
      <SeverityBadge severity="high" showLabel={false} />,
    );
    expect(container.querySelector("span")).not.toHaveTextContent("Alto");
  });

  it("applies size-based class when size is provided", () => {
    const { container } = render(<SeverityBadge severity="low" size="lg" />);
    const badge = container.firstChild as HTMLElement;
    expect(badge.className).toMatch(/text-base/);
  });
});
