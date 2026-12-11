import { afterEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen } from "@testing-library/react";
import i18n, { bacaBahasaTersimpan, gantiBahasa } from "../i18n";
import api from "../services/api";
import LanguageSwitcher from "../components/LanguageSwitcher";

afterEach(() => {
  gantiBahasa("id");
  localStorage.clear();
  vi.restoreAllMocks();
});

describe("pilihan bahasa tersimpan", () => {
  it("memakai Bahasa Indonesia bila belum ada pilihan (TEST-119)", () => {
    expect(bacaBahasaTersimpan()).toBe("id");
    expect(i18n.language).toBe("id");
    expect(document.documentElement.lang).toBe("id");
  });

  it("memakai bahasa yang pernah dipilih user", () => {
    localStorage.setItem("prism.lang", "en");

    expect(bacaBahasaTersimpan()).toBe("en");
  });

  it("kembali ke Bahasa Indonesia bila nilai tersimpan tidak dikenal", () => {
    localStorage.setItem("prism.lang", "fr");

    expect(bacaBahasaTersimpan()).toBe("id");
  });

  it("kembali ke Bahasa Indonesia bila localStorage diblokir browser", () => {
    vi.spyOn(Storage.prototype, "getItem").mockImplementation(() => {
      throw new Error("akses diblokir");
    });

    expect(bacaBahasaTersimpan()).toBe("id");
  });
});

describe("LanguageSwitcher", () => {
  it("mengganti bahasa tampilan, menyimpannya, dan memperbarui <html lang>", () => {
    render(<LanguageSwitcher />);
    expect(screen.getByRole("group", { name: "Bahasa" })).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /^ID/ })).toHaveAttribute("aria-pressed", "true");

    fireEvent.click(screen.getByRole("button", { name: /^EN/ }));

    expect(screen.getByRole("group", { name: "Language" })).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /^EN/ })).toHaveAttribute("aria-pressed", "true");
    expect(localStorage.getItem("prism.lang")).toBe("en");
    expect(document.documentElement.lang).toBe("en");
  });
});

describe("header Accept-Language", () => {
  it("mengikuti bahasa yang sedang dipakai agar pesan backend sebahasa", async () => {
    let headerTerkirim;
    api.defaults.adapter = (config) => {
      headerTerkirim = config.headers["Accept-Language"];
      return Promise.resolve({ data: {}, status: 200, statusText: "OK", headers: {}, config });
    };

    gantiBahasa("en");
    await api.get("/api/user");

    expect(headerTerkirim).toBe("en");
  });
});
