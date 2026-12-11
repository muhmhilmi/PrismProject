import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { MemoryRouter, Outlet, Route, Routes } from "react-router-dom";
import { pernyataanAPI } from "../services/pernyataanAPI";
import Pernyataan from "../pages/Pernyataan";

vi.mock("../services/pernyataanAPI", () => ({ pernyataanAPI: { fetchAll: vi.fn(), create: vi.fn() } }));

const admin = { id: 1, name: "Admin Uji", role: "admin_hr" };
const pimpinan = { id: 2, name: "Pimpinan Uji", role: "pimpinan" };
const axiosError = (status, data) => Object.assign(new Error("gagal"), { response: { status, data } });

const PANJANG = "Saya menyatakan akan menjaga kerahasiaan data pegawai dan hanya memakainya untuk keperluan dinas divisi saya.";
const versi = (n, atribut = {}) => ({
  id: `t${n}`, versi: n, is_active: false, isi_id: `Teks ID versi ${n}`, isi_en: `EN text version ${n}`,
  dibuat_oleh: n === 1 ? null : { id: 1, name: "Admin Uji" }, created_at: "2026-11-05T03:00:00Z", jumlah_dipakai: 4,
  ...atribut,
});

const renderDi = (user) =>
  render(
    <MemoryRouter initialEntries={["/pernyataan"]}>
      <Routes>
        <Route element={<Outlet context={{ user }} />}>
          <Route path="/pernyataan" element={<Pernyataan />} />
        </Route>
      </Routes>
    </MemoryRouter>
  );

beforeEach(() => {
  vi.clearAllMocks();
  pernyataanAPI.fetchAll.mockResolvedValue([versi(2, { is_active: true, isi_id: PANJANG, isi_en: `${PANJANG} (EN)` }), versi(1)]);
});

describe("template pernyataan (SCR-19)", () => {
  it("menampilkan versi aktif lebih dulu dan bisa melihat teks versi lama", async () => {
    renderDi(pimpinan);

    const daftar = within(await screen.findByRole("list", { name: "Daftar versi pernyataan" }));
    expect(daftar.getAllByRole("listitem")).toHaveLength(2);
    expect(daftar.getByText("Sistem", { exact: false })).toBeInTheDocument();
    expect(daftar.getAllByText("Dipakai 4 unduhan")).toHaveLength(2);
    expect(screen.getByText(`${PANJANG} (EN)`)).toBeInTheDocument();

    fireEvent.click(daftar.getByRole("button", { name: /Versi 1/ }));
    expect(screen.getByText("Teks ID versi 1")).toBeInTheDocument();
    expect(screen.getByText("EN text version 1")).toBeInTheDocument();
  });

  it("Pimpinan tidak melihat tombol buat versi baru", async () => {
    renderDi(pimpinan);
    await screen.findByRole("list", { name: "Daftar versi pernyataan" });
    expect(screen.queryByRole("button", { name: "Buat Versi Baru" })).not.toBeInTheDocument();
  });

  it("Admin HR membuat versi baru lewat konfirmasi; form diisi dari versi aktif", async () => {
    pernyataanAPI.create.mockResolvedValue(versi(3, { is_active: true }));
    renderDi(admin);

    fireEvent.click(await screen.findByRole("button", { name: "Buat Versi Baru" }));
    const form = within(screen.getByRole("dialog", { name: "Versi Baru (Versi 3)" }));
    const isiId = form.getByLabelText("Teks Bahasa Indonesia");
    expect(isiId).toHaveValue(PANJANG);
    const simpan = form.getByRole("button", { name: "Terbitkan Versi" });
    expect(simpan).toBeEnabled();

    // Kurang dari 100 karakter → tidak bisa diterbitkan
    fireEvent.change(isiId, { target: { value: "Terlalu pendek" } });
    expect(simpan).toBeDisabled();
    fireEvent.change(isiId, { target: { value: `  ${PANJANG} Revisi.  ` } });
    fireEvent.click(simpan);

    const konfirmasi = within(screen.getByRole("dialog", { name: "Terbitkan Versi Baru" }));
    expect(konfirmasi.getByText("Versi 3 akan menggantikan versi aktif untuk unduhan berikutnya.")).toBeInTheDocument();
    fireEvent.click(konfirmasi.getByRole("button", { name: "Terbitkan Versi" }));

    await waitFor(() =>
      expect(pernyataanAPI.create).toHaveBeenCalledWith({ isi_id: `${PANJANG} Revisi.`, isi_en: `${PANJANG} (EN)` })
    );
    expect(await screen.findByText("Versi 3 aktif untuk unduhan berikutnya.")).toBeInTheDocument();
    expect(pernyataanAPI.fetchAll).toHaveBeenCalledTimes(2);
  });

  it("galat dari server tampil di form dan form tetap terbuka", async () => {
    pernyataanAPI.create.mockRejectedValue(axiosError(422, { message: "Isi tidak valid.", errors: { isi_en: ["Teks Bahasa Inggris minimal 100 karakter."] } }));
    renderDi(admin);

    fireEvent.click(await screen.findByRole("button", { name: "Buat Versi Baru" }));
    fireEvent.click(screen.getByRole("button", { name: "Terbitkan Versi" }));
    fireEvent.click(within(screen.getByRole("dialog", { name: "Terbitkan Versi Baru" })).getByRole("button", { name: "Terbitkan Versi" }));

    const form = within(screen.getByRole("dialog", { name: "Versi Baru (Versi 3)" }));
    expect(await form.findByText("Teks Bahasa Inggris minimal 100 karakter.")).toBeInTheDocument();
  });
});
