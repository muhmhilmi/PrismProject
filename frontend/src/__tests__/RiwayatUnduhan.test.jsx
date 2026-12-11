import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { MemoryRouter, Outlet, Route, Routes } from "react-router-dom";
import { unduhanAPI } from "../services/unduhanAPI";
import { divisiAPI } from "../services/divisiAPI";
import { datasetAPI } from "../services/datasetAPI";
import RiwayatUnduhan from "../pages/RiwayatUnduhan";

vi.mock("../services/unduhanAPI", () => ({ unduhanAPI: { fetchAll: vi.fn(), fetchById: vi.fn() } }));
vi.mock("../services/divisiAPI", () => ({ divisiAPI: { fetchAll: vi.fn() } }));
vi.mock("../services/datasetAPI", () => ({ datasetAPI: { fetchAll: vi.fn() } }));

const admin = { id: 1, name: "Admin Uji", role: "admin_hr" };
const pic = { id: 3, name: "PIC Uji", role: "pic_divisi" };

const paginator = (data) => ({ data, current_page: 1, last_page: 1, from: 1, to: data.length, total: data.length });
const unduhan = {
  id: "u1", created_at: "2026-11-05T03:00:00Z", user: { id: 3, name: "PIC Uji", email: "pic@pln.co.id" },
  divisi_nama: "DIVISI KOMUNIKASI KORPORAT", dataset: { id: "ds1", judul: "Data Pegawai Oktober 2026", periode: "2026-10" },
  jumlah_kolom: 18, jumlah_baris: 3000,
  tujuan_penggunaan: "Analisis kebutuhan pelatihan pegawai", pernyataan_versi: 2, bahasa: "id",
};

const renderDi = (user, awal = "/riwayat-unduhan") =>
  render(
    <MemoryRouter initialEntries={[awal]}>
      <Routes>
        <Route element={<Outlet context={{ user }} />}>
          <Route path="/riwayat-unduhan" element={<RiwayatUnduhan />} />
        </Route>
      </Routes>
    </MemoryRouter>
  );

beforeEach(() => {
  vi.clearAllMocks();
  unduhanAPI.fetchAll.mockResolvedValue(paginator([unduhan]));
  divisiAPI.fetchAll.mockResolvedValue([{ id: "dv1", nama: "DIVISI KOMUNIKASI KORPORAT" }]);
  datasetAPI.fetchAll.mockResolvedValue(paginator([{ id: "ds1", judul: "Data Pegawai Oktober 2026" }]));
});

describe("riwayat unduhan (SCR-16)", () => {
  it("Admin HR melihat semua unduhan dan bisa memfilter tanggal, divisi, dan dataset", async () => {
    renderDi(admin);

    const baris = (await screen.findByText("pic@pln.co.id")).closest("tr");
    expect(within(baris).getByText("DIVISI KOMUNIKASI KORPORAT")).toBeInTheDocument();
    expect(within(baris).getByText("18")).toBeInTheDocument();

    fireEvent.change(await screen.findByLabelText("Divisi"), { target: { value: "dv1" } });
    await waitFor(() => expect(unduhanAPI.fetchAll).toHaveBeenLastCalledWith(expect.objectContaining({ divisi_id: "dv1", page: 1 })));
    fireEvent.change(screen.getByLabelText("Dataset"), { target: { value: "ds1" } });
    fireEvent.change(screen.getByLabelText("Dari tanggal"), { target: { value: "2026-11-01" } });
    fireEvent.change(screen.getByLabelText("Sampai tanggal"), { target: { value: "2026-11-05" } });
    await waitFor(() =>
      expect(unduhanAPI.fetchAll).toHaveBeenLastCalledWith(
        expect.objectContaining({ divisi_id: "dv1", dataset_id: "ds1", dari: "2026-11-01", sampai: "2026-11-05" })
      )
    );
  });

  it("PIC hanya punya filter tanggal (cakupan divisi dibatasi server)", async () => {
    renderDi(pic);

    expect(await screen.findByText("pic@pln.co.id")).toBeInTheDocument();
    expect(screen.getByLabelText("Dari tanggal")).toBeInTheDocument();
    expect(screen.queryByLabelText("Divisi")).not.toBeInTheDocument();
    expect(screen.queryByLabelText("Dataset")).not.toBeInTheDocument();
    expect(divisiAPI.fetchAll).not.toHaveBeenCalled();
    expect(datasetAPI.fetchAll).not.toHaveBeenCalled();
  });

  it("judul halaman: PIC melihat Riwayat Unduhan Saya, Admin HR Riwayat Unduhan", async () => {
    const { unmount } = renderDi(pic);
    expect(await screen.findByRole("heading", { name: "Riwayat Unduhan Saya" })).toBeInTheDocument();
    unmount();

    renderDi(admin);
    expect(await screen.findByRole("heading", { name: "Riwayat Unduhan" })).toBeInTheDocument();
  });

  it("tombol Lihat Rekap hanya untuk Admin HR", async () => {
    renderDi(admin);
    await screen.findByText("pic@pln.co.id");
    expect(screen.getByRole("link", { name: "Lihat Rekap" })).toHaveAttribute("href", "/rekap");
  });

  it.each([["Pimpinan", { id: 2, name: "Pimpinan", role: "pimpinan" }], ["PIC", pic]])("%s tidak melihat tombol Lihat Rekap", async (_, u) => {
    renderDi(u);
    await screen.findByText("pic@pln.co.id");
    expect(screen.queryByRole("link", { name: "Lihat Rekap" })).not.toBeInTheDocument();
  });

  it("filter awal dibaca dari query string", async () => {
    renderDi(admin, "/riwayat-unduhan?divisi_id=dv1&user_id=3");
    await screen.findByText("pic@pln.co.id");
    expect(unduhanAPI.fetchAll).toHaveBeenCalledWith(expect.objectContaining({ divisi_id: "dv1", user_id: "3" }));
  });

  it("menampilkan teks kosong bila tidak ada unduhan", async () => {
    unduhanAPI.fetchAll.mockResolvedValue(paginator([]));
    renderDi(pic);
    expect(await screen.findByText("Belum ada unduhan pada rentang ini.")).toBeInTheDocument();
  });

  it("detail menampilkan teks pernyataan yang disetujui, kolom, hash, dan perangkat", async () => {
    unduhanAPI.fetchById.mockResolvedValue({
      ...unduhan, nama_file: "PRISM_2026-10_KOMKORP_20261105T1000.xlsx", hash_file: "ab12cd34",
      ip_address: "10.0.0.5", user_agent: "Mozilla/5.0 Uji",
      pernyataan_teks: "Saya menyatakan menjaga kerahasiaan data pegawai.",
      kolom_diunduh: [{ kode: "nip", nama: "NIP" }, { kode: "nama", nama: "Nama" }],
    });
    renderDi(admin);

    fireEvent.click(await screen.findByRole("button", { name: "Detail" }));
    const dialog = within(await screen.findByRole("dialog", { name: "Detail Unduhan" }));
    expect(unduhanAPI.fetchById).toHaveBeenCalledWith("u1");
    expect(dialog.getByText("Saya menyatakan menjaga kerahasiaan data pegawai.")).toBeInTheDocument();
    expect(dialog.getByText("Pernyataan yang disetujui (versi 2, ID)")).toBeInTheDocument();
    expect(dialog.getByText("Kolom yang diunduh (2 kolom, 3.000 baris)")).toBeInTheDocument();
    expect(dialog.getByText("NIP, Nama")).toBeInTheDocument();
    expect(dialog.getByText("SHA-256 ab12cd34")).toBeInTheDocument();
    expect(dialog.getByText(/10\.0\.0\.5 · Mozilla\/5\.0 Uji/)).toBeInTheDocument();
  });
});
