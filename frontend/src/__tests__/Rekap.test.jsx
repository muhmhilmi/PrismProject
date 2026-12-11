import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import { rekapAPI } from "../services/rekapAPI";
import { datasetAPI } from "../services/datasetAPI";
import Rekap from "../pages/Rekap";

vi.mock("../services/rekapAPI", () => ({ rekapAPI: { ringkasan: vi.fn(), perDivisi: vi.fn(), perPengguna: vi.fn() } }));
vi.mock("../services/datasetAPI", () => ({ datasetAPI: { fetchAll: vi.fn() } }));

const paginator = (data) => ({ data, current_page: 1, last_page: 1, from: 1, to: data.length, total: data.length });
const ringkasan = {
  dataset_terbaru: { id: "ds1", judul: "Data Pegawai Oktober 2026", periode: "2026-10", diterbitkan_pada: "2026-11-02T03:00:00Z", jumlah_baris: 3000 },
  distribusi: { total: 3, aktif: 2, sudah_unduh: 2, belum_unduh: 1 },
  unduhan_30_hari: 118,
  pengguna_aktif: 97,
};
const barisDivisi = (atribut = {}) => ({
  id: "d1", divisi: { id: "dv1", nama: "DIVISI KOMUNIKASI KORPORAT" }, paket_kolom: { id: "p1", jumlah_kolom: 18 },
  mode: "recurring", status_efektif: "aktif", berlaku_sampai: "2026-11-09T03:00:00Z", jumlah_unduhan: 2,
  pengunduh_terakhir: { id: 3, name: "Siti PIC" }, unduhan_terakhir_pada: "2026-11-04T02:00:00Z", ...atribut,
});

const renderRekap = () => render(<MemoryRouter><Rekap /></MemoryRouter>);

beforeEach(() => {
  vi.clearAllMocks();
  rekapAPI.ringkasan.mockResolvedValue(ringkasan);
  datasetAPI.fetchAll.mockResolvedValue(paginator([
    { id: "ds1", judul: "Data Pegawai Oktober 2026", periode: "2026-10" },
    { id: "ds0", judul: "Data Pegawai September 2026", periode: "2026-09" },
  ]));
  rekapAPI.perDivisi.mockResolvedValue(paginator([
    barisDivisi(),
    barisDivisi({ id: "d2", divisi: { id: "dv2", nama: "DIVISI HUKUM" }, mode: "sekali", status_efektif: "kedaluwarsa", jumlah_unduhan: 0, pengunduh_terakhir: null, unduhan_terakhir_pada: null }),
  ]));
  rekapAPI.perPengguna.mockResolvedValue(paginator([{
    user: { id: 3, name: "Siti PIC", email: "siti@pln.co.id" }, divisi: { id: "dv1", nama: "DIVISI KOMUNIKASI KORPORAT" },
    jumlah_unduhan: 5, jumlah_dataset: 2, unduhan_terakhir_pada: "2026-11-04T02:00:00Z",
  }]));
});

describe("rekap (SCR-18)", () => {
  it("ringkasan dan tab Per Divisi untuk dataset terbaru; baris menuju riwayat terfilter", async () => {
    renderRekap();

    expect(await screen.findByText("2 dari 3")).toBeInTheDocument();
    expect(screen.getByText("1 belum mengunduh · 2 masih bisa mengunduh")).toBeInTheDocument();
    expect(datasetAPI.fetchAll).toHaveBeenCalledWith({ status: "terbit", per_page: 100 });

    const baris = (await screen.findByRole("link", { name: "DIVISI KOMUNIKASI KORPORAT" })).closest("tr");
    expect(within(baris).getByText("Siti PIC")).toBeInTheDocument();
    expect(within(baris).getByText("Otomatis tiap bulan")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "DIVISI KOMUNIKASI KORPORAT" })).toHaveAttribute("href", "/riwayat-unduhan?divisi_id=dv1&dataset_id=ds1");
    const hukum = screen.getByRole("link", { name: "DIVISI HUKUM" }).closest("tr");
    expect(within(hukum).getByText("Belum mengunduh")).toBeInTheDocument();
    expect(within(hukum).getByText("Masa unduh habis")).toBeInTheDocument();
    expect(screen.getByLabelText("Dataset")).toHaveValue("ds1");
  });

  it("memilih dataset lain memuat ulang per divisi", async () => {
    renderRekap();
    await screen.findByRole("link", { name: "DIVISI HUKUM" });

    fireEvent.change(screen.getByLabelText("Dataset"), { target: { value: "ds0" } });

    await waitFor(() => expect(rekapAPI.perDivisi).toHaveBeenLastCalledWith({ dataset_id: "ds0", page: 1 }));
  });

  it("tab Per Individu dengan filter tanggal; baris menuju riwayat pengguna", async () => {
    renderRekap();
    await screen.findByRole("link", { name: "DIVISI HUKUM" });

    fireEvent.click(screen.getByRole("tab", { name: "Per Individu" }));
    const link = await screen.findByRole("link", { name: "Siti PIC" });
    expect(link).toHaveAttribute("href", "/riwayat-unduhan?user_id=3");
    expect(within(link.closest("tr")).getByText("5")).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText("Dari tanggal"), { target: { value: "2026-10-01" } });
    await waitFor(() => expect(rekapAPI.perPengguna).toHaveBeenLastCalledWith({ dari: "2026-10-01", sampai: "", page: 1 }));
  });

  it("belum ada dataset terbit → teks kosong", async () => {
    rekapAPI.ringkasan.mockResolvedValue({ ...ringkasan, dataset_terbaru: null });
    datasetAPI.fetchAll.mockResolvedValue(paginator([]));
    rekapAPI.perDivisi.mockResolvedValue(paginator([]));
    renderRekap();

    expect(await screen.findByText("Belum ada dataset terbit.")).toBeInTheDocument();
    expect(screen.queryByRole("tablist")).not.toBeInTheDocument();
  });
});
