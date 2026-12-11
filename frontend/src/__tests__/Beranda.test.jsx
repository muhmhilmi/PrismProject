import { beforeEach, describe, expect, it, vi } from "vitest";
import { render, screen, within } from "@testing-library/react";
import { MemoryRouter, Outlet, Route, Routes } from "react-router-dom";
import { datasetAPI } from "../services/datasetAPI";
import { kolomAPI } from "../services/kolomAPI";
import { rekapAPI } from "../services/rekapAPI";
import { dataSayaAPI } from "../services/dataSayaAPI";
import Beranda from "../pages/Beranda";

vi.mock("../services/datasetAPI", () => ({ datasetAPI: { fetchAll: vi.fn() } }));
vi.mock("../services/kolomAPI", () => ({ kolomAPI: { fetchAll: vi.fn() } }));
vi.mock("../services/rekapAPI", () => ({ rekapAPI: { ringkasan: vi.fn(), beranda: vi.fn() } }));
vi.mock("../services/dataSayaAPI", () => ({ dataSayaAPI: { fetchAll: vi.fn() } }));

const jamLagi = (jam) => new Date(Date.now() + jam * 3600 * 1000).toISOString();
const distribusi = (id, jam) => ({ id, dataset: { judul: `Data Pegawai ${id}`, periode: "2026-10" }, berlaku_sampai: jamLagi(jam) });
const ringkasan = {
  dataset_terbaru: { id: "ds1", judul: "Data Pegawai Oktober 2026", periode: "2026-10", diterbitkan_pada: "2026-11-02T03:00:00Z", jumlah_baris: 3000 },
  distribusi: { total: 3, aktif: 2, sudah_unduh: 2, belum_unduh: 1 },
  unduhan_30_hari: 118,
  pengguna_aktif: 97,
};

const renderSebagai = (role) =>
  render(
    <MemoryRouter>
      <Routes>
        <Route element={<Outlet context={{ user: { id: 1, name: "Uji", role } }} />}>
          <Route path="/" element={<Beranda />} />
        </Route>
      </Routes>
    </MemoryRouter>
  );

const berandaKosong = { statistik: { dataset_terbit: 0, divisi_berakses: 0, contoh_divisi: [], unduhan_7_hari: 0 }, aktivitas: [] };

beforeEach(() => {
  vi.clearAllMocks();
  rekapAPI.beranda.mockResolvedValue(berandaKosong);
});

describe("beranda per peran (SCR-03, FR-091)", () => {
  it("PIC dengan 1 distribusi aktif melihat \"1 data siap diunduh\" (TEST-117, AC-091-1)", async () => {
    dataSayaAPI.fetchAll.mockResolvedValue([distribusi("a", 100)]);
    renderSebagai("pic_divisi");

    expect(await screen.findByText(/1 data siap diunduh/)).toBeInTheDocument();
    expect(screen.getByRole("heading", { name: "Data Pegawai a" })).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Unduh sekarang" })).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Lihat data siap unduh" })).toHaveAttribute("href", "/data-saya");
    expect(screen.queryByText(/Segera berakhir/)).not.toBeInTheDocument();
    expect(dataSayaAPI.fetchAll).toHaveBeenCalledWith();
  });

  it("PIC melihat daftar yang berakhir kurang dari 48 jam", async () => {
    dataSayaAPI.fetchAll.mockResolvedValue([distribusi("a", 100), distribusi("b", 47), distribusi("c", 5)]);
    renderSebagai("pic_divisi");

    const daftar = within((await screen.findByText(/Segera berakhir/)).closest("section"));
    expect(daftar.getAllByRole("listitem")).toHaveLength(2);
    expect(daftar.getByText("Data Pegawai b")).toBeInTheDocument();
    expect(daftar.queryByText("Data Pegawai a")).not.toBeInTheDocument();
  });

  it("PIC tanpa data", async () => {
    dataSayaAPI.fetchAll.mockResolvedValue([]);
    renderSebagai("pic_divisi");
    expect(await screen.findByRole("heading", { name: "Belum ada data untuk diunduh" })).toBeInTheDocument();
  });

  it("Admin HR melihat dataset terakhir, pintasan, dan jumlah kolom yang perlu ditinjau", async () => {
    datasetAPI.fetchAll.mockResolvedValue({ data: [{ id: "ds9", judul: "Data Pegawai November 2026", periode: "2026-11", status: "draft" }] });
    kolomAPI.fetchAll.mockResolvedValue([{ klasifikasi_ditinjau: false }, { klasifikasi_ditinjau: false }, { klasifikasi_ditinjau: true }]);
    renderSebagai("admin_hr");

    expect(await screen.findByText("Data Pegawai November 2026")).toBeInTheDocument();
    expect(screen.getByText("Draft")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Lihat detail" })).toHaveAttribute("href", "/dataset/ds9");
    expect(screen.getByRole("link", { name: "Unggah Data" })).toHaveAttribute("href", "/dataset/unggah");
    expect(screen.getByText("Format yang didukung: .xlsx (maks. 100 MB, boleh banyak sheet)")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Beri Akses" })).toHaveAttribute("href", "/pemberian-akses/baru");
    const tindakan = within(screen.getByRole("region", { name: "Perlu tindakan Anda" }));
    expect(tindakan.getByText("2 kolom belum ditinjau tingkat kerahasiaannya")).toBeInTheDocument();
    expect(tindakan.getByRole("link", { name: "Tinjau kolom" })).toHaveAttribute("href", "/kolom?perlu_ditinjau=1");
    expect(datasetAPI.fetchAll).toHaveBeenCalledWith({ per_page: 1 });
  });

  it("Admin HR tanpa dataset dan tanpa kolom perlu ditinjau", async () => {
    datasetAPI.fetchAll.mockResolvedValue({ data: [] });
    kolomAPI.fetchAll.mockResolvedValue([{ klasifikasi_ditinjau: true }]);
    renderSebagai("admin_hr");

    expect(await screen.findByText(/Belum ada data\. Mulai/)).toBeInTheDocument();
    expect(screen.getByText("Semua kolom sudah ditinjau klasifikasinya.")).toBeInTheDocument();
    expect(screen.getByText(/Semua beres/)).toBeInTheDocument();
  });

  it("Pimpinan melihat ringkasan rekap dan tautan ke Rekap", async () => {
    rekapAPI.ringkasan.mockResolvedValue(ringkasan);
    renderSebagai("pimpinan");

    expect(await screen.findByText("2 dari 3")).toBeInTheDocument();
    expect(screen.getByText("Oktober 2026")).toBeInTheDocument();
    expect(screen.getByText("118")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Buka Rekap" })).toHaveAttribute("href", "/rekap");
  });

  it("Pimpinan tanpa dataset terbit", async () => {
    rekapAPI.ringkasan.mockResolvedValue({ ...ringkasan, dataset_terbaru: null, distribusi: { total: 0, aktif: 0, sudah_unduh: 0, belum_unduh: 0 } });
    renderSebagai("pimpinan");
    expect((await screen.findAllByText("Belum ada dataset terbit.")).length).toBeGreaterThan(0);
  });

  it("Admin HR: kartu angka & aktivitas terakhir dari data asli, dengan tautan rincian", async () => {
    datasetAPI.fetchAll.mockResolvedValue({ data: [] });
    kolomAPI.fetchAll.mockResolvedValue([]);
    const menitLalu = (m) => new Date(Date.now() - m * 60000).toISOString();
    rekapAPI.beranda.mockResolvedValue({
      statistik: { dataset_terbit: 18, divisi_berakses: 12, contoh_divisi: ["DIVISI AKUNTANSI", "DIVISI HUKUM", "DIVISI KEUANGAN"], unduhan_7_hari: 47 },
      aktivitas: [
        { id: 3, created_at: menitLalu(10), action: "data_diunduh",
          pelaku: { id: 7, nama: "Budi Santoso", peran: "pic_divisi", divisi: "DIVISI AKUNTANSI" },
          objek: { jenis: "unduhan", id: "u1", label: "Data Pegawai Oktober 2026", dataset_id: "ds1" } },
        { id: 2, created_at: menitLalu(45), action: "akses_dicabut",
          pelaku: { id: 1, nama: "Siti Pratiwi", peran: "admin_hr", divisi: null },
          objek: { jenis: "akses", id: "pa1", label: "DIVISI HUKUM" } },
        { id: 1, created_at: menitLalu(120), action: "dataset_diunggah",
          pelaku: { id: 1, nama: "Siti Pratiwi", peran: "admin_hr", divisi: null },
          objek: { jenis: "dataset", id: "ds2", label: "Data Pegawai November 2026" } },
      ],
    });
    renderSebagai("admin_hr");

    await screen.findByText("Termasuk DIVISI AKUNTANSI, DIVISI HUKUM, DIVISI KEUANGAN");
    const angka = screen.getAllByRole("definition").map((dd) => dd.textContent);
    expect(angka).toContain("18 bulan");
    expect(angka).toContain("12 Divisi");
    expect(screen.getByText("Termasuk DIVISI AKUNTANSI, DIVISI HUKUM, DIVISI KEUANGAN")).toBeInTheDocument();
    expect(angka).toContain("47 kali");

    const daftar = within(screen.getByRole("region", { name: "Aktivitas terakhir" }));
    const baris = daftar.getAllByRole("listitem");
    expect(baris).toHaveLength(3);
    expect(baris[0]).toHaveTextContent("BS");
    expect(baris[0]).toHaveTextContent("Budi Santoso (DIVISI AKUNTANSI) mengunduh Data Pegawai Oktober 2026");
    expect(baris[0]).toHaveTextContent("10 menit yang lalu");
    expect(within(baris[0]).getByRole("link", { name: /Lihat rincian/ })).toHaveAttribute("href", "/riwayat-unduhan?user_id=7&dataset_id=ds1");
    expect(baris[1]).toHaveTextContent("Siti Pratiwi (Admin HR) mencabut akses DIVISI HUKUM");
    expect(within(baris[1]).getByRole("link", { name: /Lihat rincian/ })).toHaveAttribute("href", "/pemberian-akses");
    expect(within(baris[2]).getByRole("link", { name: /Lihat rincian/ })).toHaveAttribute("href", "/dataset/ds2");
    expect(daftar.getByRole("link", { name: "Lihat semua riwayat aktivitas" })).toHaveAttribute("href", "/audit-log");
  });

  it("Admin HR tanpa aktivitas & tanpa pemberian akses", async () => {
    datasetAPI.fetchAll.mockResolvedValue({ data: [] });
    kolomAPI.fetchAll.mockResolvedValue([]);
    renderSebagai("admin_hr");

    expect(await screen.findByText("Belum ada aktivitas.")).toBeInTheDocument();
    expect(screen.getByText("Belum ada pemberian akses aktif")).toBeInTheDocument();
    expect(screen.getAllByRole("definition").map((dd) => dd.textContent)).toContain("0 bulan");
  });
});
