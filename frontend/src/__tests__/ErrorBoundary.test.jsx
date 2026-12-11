import { afterEach, describe, expect, it, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import ErrorBoundary from "../components/ErrorBoundary";

function Rusak() {
  throw new Error("galat render berisi data rahasia 9X00001ZZ");
}

afterEach(() => vi.restoreAllMocks());

describe("ErrorBoundary (SCR-20)", () => {
  it("galat render → halaman 500 tanpa detail galat", () => {
    // React mencetak galat yang tertangkap ke console; senyapkan agar keluaran test bersih
    vi.spyOn(console, "error").mockImplementation(() => {});

    render(
      <MemoryRouter>
        <ErrorBoundary description="Terjadi kesalahan saat menampilkan halaman ini.">
          <Rusak />
        </ErrorBoundary>
      </MemoryRouter>
    );

    expect(screen.getByText("500")).toBeInTheDocument();
    expect(screen.getByText("Terjadi kesalahan saat menampilkan halaman ini.")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Kembali ke beranda" })).toHaveAttribute("href", "/");
    expect(screen.queryByText(/9X00001ZZ/)).not.toBeInTheDocument();
  });

  it("tanpa galat menampilkan isi seperti biasa", () => {
    render(<ErrorBoundary description="x"><p>Isi halaman</p></ErrorBoundary>);
    expect(screen.getByText("Isi halaman")).toBeInTheDocument();
  });
});
