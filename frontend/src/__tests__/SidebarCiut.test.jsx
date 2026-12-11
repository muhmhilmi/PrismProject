import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, within } from "@testing-library/react";
import { MemoryRouter, Outlet, Route, Routes } from "react-router-dom";
import MainLayout from "../layouts/MainLayout";

vi.mock("../services/authAPI", () => ({ authAPI: { logout: vi.fn() } }));

const admin = { id: 1, name: "Siti Pratiwi", role: "admin_hr", divisi: null, must_change_password: false };
let desktop = true;

const renderLayout = () =>
  render(
    <MemoryRouter initialEntries={["/"]}>
      <Routes>
        <Route element={<Outlet context={{ user: admin, setUser: vi.fn() }} />}>
          <Route element={<MainLayout />}>
            <Route path="*" element={<p>Isi halaman</p>} />
          </Route>
        </Route>
      </Routes>
    </MemoryRouter>
  );

beforeEach(() => {
  window.localStorage.clear();
  desktop = true;
  window.matchMedia = vi.fn().mockImplementation((query) => ({
    matches: query.includes("min-width: 1024px") ? desktop : false,
    media: query,
    onchange: null,
    addListener: vi.fn(),
    removeListener: vi.fn(),
    addEventListener: vi.fn(),
    removeEventListener: vi.fn(),
    dispatchEvent: vi.fn(),
  }));
  if (window.HTMLDialogElement) {
    window.HTMLDialogElement.prototype.showModal = vi.fn(function showModal() { this.open = true; });
    window.HTMLDialogElement.prototype.close = vi.fn(function close() { this.open = false; });
  }
});

describe("navigasi sidebar responsif", () => {
  it("menyembunyikan sidebar desktop sepenuhnya melalui tombol hamburger", () => {
    renderLayout();

    const tombol = screen.getByRole("button", { name: "Tutup menu" });
    expect(tombol).toHaveAttribute("aria-expanded", "true");
    fireEvent.click(tombol);

    expect(screen.getByRole("button", { name: "Buka menu" })).toHaveAttribute("aria-expanded", "false");
    expect(window.localStorage.getItem("prism.sidebarTerbuka")).toBe("0");
    expect(document.getElementById("prism-desktop-sidebar")).toHaveAttribute("aria-hidden", "true");
    expect(screen.getByText("Isi halaman")).toBeInTheDocument();
  });

  it("memulihkan preferensi sidebar setelah halaman dimuat ulang", () => {
    window.localStorage.setItem("prism.sidebarTerbuka", "0");
    renderLayout();

    expect(screen.getByRole("button", { name: "Buka menu" })).toHaveAttribute("aria-expanded", "false");
  });

  it("menggunakan drawer pada layar kecil", () => {
    desktop = false;
    renderLayout();

    fireEvent.click(screen.getByRole("button", { name: "Buka menu" }));
    expect(screen.getByRole("dialog", { name: "Menu" })).toBeInTheDocument();
    expect(within(screen.getByRole("dialog")).getByRole("navigation", { name: "Menu utama" })).toBeInTheDocument();
  });

  it("menyediakan tautan lewati ke konten utama dan membatasi lebar konten secara terpusat", () => {
    renderLayout();

    expect(screen.getByRole("link", { name: "Lewati ke konten utama" })).toHaveAttribute("href", "#konten-utama");
    expect(screen.getByRole("main")).toHaveAttribute("id", "konten-utama");
    expect(screen.getByRole("main").firstElementChild).toHaveClass("max-w-[1720px]");
  });
});
