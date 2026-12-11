import { describe, expect, it } from "vitest";
import { render, screen } from "@testing-library/react";
import { MemoryRouter, Outlet, Route, Routes } from "react-router-dom";
import RoleGuard from "../components/RoleGuard";

// Tiru susunan route di App.jsx: user diteruskan lewat Outlet context
const renderHalamanDivisi = (role) =>
  render(
    <MemoryRouter initialEntries={["/divisi"]}>
      <Routes>
        <Route element={<Outlet context={{ user: { role } }} />}>
          <Route element={<RoleGuard roles={["admin_hr", "pimpinan"]} />}>
            <Route path="/divisi" element={<p>Isi halaman divisi</p>} />
          </Route>
        </Route>
      </Routes>
    </MemoryRouter>
  );

describe("RoleGuard", () => {
  it("menampilkan halaman bila peran user diizinkan", () => {
    renderHalamanDivisi("pimpinan");

    expect(screen.getByText("Isi halaman divisi")).toBeInTheDocument();
  });

  it("menampilkan halaman 403 bila peran user tidak diizinkan", () => {
    renderHalamanDivisi("pic_divisi");

    expect(screen.getByRole("heading", { name: "403" })).toBeInTheDocument();
    expect(screen.queryByText("Isi halaman divisi")).not.toBeInTheDocument();
  });
});
