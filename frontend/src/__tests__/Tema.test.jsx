import { beforeEach, describe, expect, it } from "vitest";
import { fireEvent, render, screen } from "@testing-library/react";
import PemilihTema from "../components/PemilihTema";
import { temaBerlaku } from "../utils/tema";

beforeEach(() => {
  window.localStorage.clear();
  delete document.documentElement.dataset.theme;
});

describe("pemilih tema", () => {
  it("default ikuti perangkat; Gelap/Terang dipasang di <html> dan diingat", () => {
    render(<><PemilihTema /><PemilihTema /></>);
    const [sistem] = screen.getAllByRole("button", { name: "Ikuti perangkat" });
    expect(sistem).toHaveAttribute("aria-pressed", "true");

    fireEvent.click(screen.getAllByRole("button", { name: "Gelap" })[0]);
    expect(document.documentElement.dataset.theme).toBe("dark");
    expect(window.localStorage.getItem("prism.tema")).toBe("gelap");
    // Pemilih lain di halaman ikut berubah
    expect(screen.getAllByRole("button", { name: "Gelap" })[1]).toHaveAttribute("aria-pressed", "true");

    fireEvent.click(screen.getAllByRole("button", { name: "Terang" })[1]);
    expect(document.documentElement.dataset.theme).toBe("light");
  });

  it("ikuti perangkat memakai prefers-color-scheme", () => {
    expect(temaBerlaku("gelap")).toBe("dark");
    expect(temaBerlaku("terang")).toBe("light");
    expect(["light", "dark"]).toContain(temaBerlaku("sistem"));
  });
});
