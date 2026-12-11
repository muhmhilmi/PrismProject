import { describe, expect, it } from "vitest";
import { render, screen } from "@testing-library/react";
import HeaderHalaman from "../components/HeaderHalaman";

describe("HeaderHalaman", () => {
  it("tombol tidak membungkus dan tidak terdesak, penjelasan dibatasi lebarnya", () => {
    render(<HeaderHalaman judul="Judul" penjelasan="Penjelasan singkat."><button type="button">Buat Versi Baru</button></HeaderHalaman>);

    expect(screen.getByRole("heading", { level: 2, name: "Judul" })).toBeInTheDocument();
    expect(screen.getByText("Penjelasan singkat.")).toHaveClass("max-w-2xl");
    expect(screen.getByRole("button", { name: "Buat Versi Baru" }).parentElement).toHaveClass("whitespace-nowrap", "shrink-0");
  });

  it("tanpa tombol dan tanpa penjelasan: hanya judul", () => {
    const { container } = render(<HeaderHalaman judul="Judul">{false}</HeaderHalaman>);

    expect(container.querySelector(".shrink-0")).toBeNull();
    expect(container.querySelector("p")).toBeNull();
  });
});
