import { afterEach, describe, expect, it } from "vitest";
import { fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { gantiBahasa } from "../i18n";
import AuthLayout from "../layouts/AuthLayout";
import Login from "../pages/auth/Login";

const renderLogin = () =>
  render(
    <MemoryRouter initialEntries={["/login"]}>
      <Routes>
        <Route element={<AuthLayout />}>
          <Route path="/login" element={<Login />} />
        </Route>
      </Routes>
    </MemoryRouter>
  );

afterEach(() => {
  gantiBahasa("id");
  localStorage.clear();
});

describe("halaman login dalam dua bahasa", () => {
  it("tampil dalam Bahasa Indonesia secara default", () => {
    renderLogin();

    expect(screen.getByRole("heading", { name: "Selamat Datang" })).toBeInTheDocument();
    expect(screen.getByLabelText("Email")).toHaveAttribute("type", "email");
    expect(screen.getByLabelText("Password")).toHaveAttribute("type", "password");
    expect(screen.getByRole("button", { name: "Masuk ke PRISM" })).toBeInTheDocument();
    expect(screen.getByText("Lupa password? Hubungi Admin HR untuk reset.")).toBeInTheDocument();
  });

  it("seluruh teks berganti ke English saat bahasa diganti", () => {
    gantiBahasa("en");
    renderLogin();

    expect(screen.getByRole("heading", { name: "Welcome" })).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Sign in to PRISM" })).toBeInTheDocument();
    expect(screen.getByText("Forgot your password? Contact HR Admin for a reset.")).toBeInTheDocument();
    expect(screen.getByText(/Employee data distribution that is/)).toBeInTheDocument();
  });
});

describe("isi halaman login", () => {
  it("informasi pencatatan audit berupa teks, bukan checkbox persetujuan", () => {
    renderLogin();

    expect(screen.queryByRole("checkbox")).not.toBeInTheDocument();
    expect(screen.getByText(/termasuk alamat IP, tercatat otomatis/)).toBeInTheDocument();
  });

  it("tidak memuat klaim yang tidak benar (ISO, enkripsi end-to-end, NDA, versi/node)", () => {
    const { container } = renderLogin();
    const teks = container.textContent;

    // Akronim dicek peka huruf besar agar "NDA" tidak cocok dengan kata "Anda"
    expect(teks).not.toMatch(/\bISO\b|27001|\bNDA\b|UU PDP|Node:|\bv\d+\.\d+/);
    expect(teks).not.toMatch(/end-to-end|bertingkat|tersertifikasi/i);
    expect(screen.getByText("Hanya kolom yang dibutuhkan")).toBeInTheDocument();
    expect(screen.getByText("Semua aktivitas tercatat")).toBeInTheDocument();
    expect(screen.getByText("Pernyataan Kerahasiaan")).toBeInTheDocument();
  });

  it("password bisa ditampilkan dan Caps Lock diberi tahu", () => {
    renderLogin();
    const password = screen.getByLabelText("Password");
    const tombol = screen.getByRole("button", { name: "Tampilkan password" });
    expect(password).toHaveAttribute("type", "password");
    fireEvent.click(tombol);
    expect(password).toHaveAttribute("type", "text");
    expect(tombol).toHaveAttribute("aria-pressed", "true");

    fireEvent.keyUp(password, { key: "A", modifierCapsLock: true });
    expect(screen.getByText(/Caps Lock sedang aktif/)).toBeInTheDocument();
    fireEvent.keyUp(password, { key: "a", modifierCapsLock: false });
    expect(screen.queryByText(/Caps Lock sedang aktif/)).not.toBeInTheDocument();
  });
});
