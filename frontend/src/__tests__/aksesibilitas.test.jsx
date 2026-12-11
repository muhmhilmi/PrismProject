import axe from "axe-core";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter, Outlet, Route, Routes } from "react-router-dom";
import { dataSayaAPI } from "../services/dataSayaAPI";
import { pernyataanAPI } from "../services/pernyataanAPI";
import { auditLogAPI } from "../services/auditLogAPI";
import { rekapAPI } from "../services/rekapAPI";
import { datasetAPI } from "../services/datasetAPI";
import { kolomAPI } from "../services/kolomAPI";
import { pemberianAksesAPI } from "../services/pemberianAksesAPI";
import { divisiAPI } from "../services/divisiAPI";
import AuthLayout from "../layouts/AuthLayout";
import MainLayout from "../layouts/MainLayout";
import Login from "../pages/auth/Login";
import GantiPassword from "../pages/auth/GantiPassword";
import DataSaya from "../pages/DataSaya";
import AuditLog from "../pages/AuditLog";
import Rekap from "../pages/Rekap";
import DatasetUnggah from "../pages/DatasetUnggah";
import Divisi from "../pages/Divisi";
import Beranda from "../pages/Beranda";
import Bantuan from "../pages/Bantuan";
import PemberianAkses from "../pages/PemberianAkses";
import PemberianAksesForm from "../pages/PemberianAksesForm";
import PenandaTahap from "../components/dataset/PenandaTahap";
import TahapSelesai from "../components/dataset/TahapSelesai";
import TahapValidasiKolom from "../components/dataset/TahapValidasiKolom";

vi.mock("../services/dataSayaAPI", () => ({ dataSayaAPI: { fetchAll: vi.fn(), fetchById: vi.fn(), unduh: vi.fn() } }));
vi.mock("../services/pernyataanAPI", () => ({ pernyataanAPI: { aktif: vi.fn() } }));
vi.mock("../services/auditLogAPI", () => ({ auditLogAPI: { fetchAll: vi.fn(), pilihan: vi.fn() } }));
vi.mock("../services/rekapAPI", () => ({ rekapAPI: { ringkasan: vi.fn(), perDivisi: vi.fn(), perPengguna: vi.fn(), beranda: vi.fn() } }));
vi.mock("../services/kolomAPI", () => ({ kolomAPI: { fetchAll: vi.fn() } }));
vi.mock("../services/pemberianAksesAPI", () => ({ pemberianAksesAPI: { fetchAll: vi.fn(), fetchDistribusi: vi.fn(), fetchKolom: vi.fn(), fetchById: vi.fn() } }));
vi.mock("../services/divisiAPI", () => ({ divisiAPI: { fetchAll: vi.fn() } }));
vi.mock("../services/datasetAPI", () => ({ datasetAPI: { fetchAll: vi.fn(), create: vi.fn() } }));

// NFR-A01: aturan WCAG 2.1 A/AA dari axe-core. Kontras warna tidak bisa dihitung di jsdom
// (tanpa layout & CSS) — diverifikasi desainer pada token warna (Bagian 15.6).
const pelanggaran = async (elemen) => {
  const hasil = await axe.run(elemen, {
    runOnly: { type: "tag", values: ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"] },
    rules: { "color-contrast": { enabled: false } },
  });
  return hasil.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(" ")).join(", ")}`);
};

const paginator = (data) => ({ data, current_page: 1, last_page: 1, from: 1, to: data.length, total: data.length });
const admin = { id: 1, name: "Admin Uji", role: "admin_hr", must_change_password: false };
const pic = { id: 3, name: "PIC Uji", role: "pic_divisi", must_change_password: false, divisi: { nama: "DIVISI HUKUM" } };

const dalamLayout = (user, halaman, path = "/") =>
  render(
    <MemoryRouter initialEntries={[path]}>
      <Routes>
        <Route element={<Outlet context={{ user, setUser: vi.fn() }} />}>
          <Route element={<MainLayout />}>
            <Route path={path} element={halaman} />
          </Route>
        </Route>
      </Routes>
    </MemoryRouter>
  );

beforeEach(() => {
  vi.clearAllMocks();
  dataSayaAPI.fetchAll.mockResolvedValue([{
    id: "d1", status_efektif: "aktif", dataset: { judul: "Data Pegawai Oktober 2026", periode: "2026-10" },
    tersedia_pada: "2026-11-02T03:00:00Z",
    berlaku_sampai: new Date(Date.now() + 72 * 3600 * 1000).toISOString(), jumlah_kolom: 2, jumlah_unduhan_divisi: 0,
  }]);
  dataSayaAPI.fetchById.mockResolvedValue({
    dataset: { judul: "Data Pegawai Oktober 2026", periode: "2026-10" }, jumlah_baris: 3000,
    kolom: [{ kode: "nip", nama: "NIP", klasifikasi: "pribadi" }], kolom_tidak_tersedia: [],
  });
  pernyataanAPI.aktif.mockResolvedValue({ id: "t1", versi: 1, isi_id: "Saya menyatakan menjaga kerahasiaan data.", isi_en: "I declare." });
  auditLogAPI.fetchAll.mockResolvedValue(paginator([{
    id: 1, created_at: "2026-11-05T03:00:00Z", user: { id: 1, name: "Admin Uji", email: "admin@pln.co.id" },
    action: "login", object_type: null, object_id: null, metadata: null, ip_address: "10.0.0.1",
  }]));
  auditLogAPI.pilihan.mockResolvedValue({ action: ["login"], object_type: [], user: [{ id: 1, name: "Admin Uji", email: "admin@pln.co.id" }] });
  rekapAPI.ringkasan.mockResolvedValue({
    dataset_terbaru: { id: "ds1", judul: "Data Pegawai Oktober 2026", periode: "2026-10", diterbitkan_pada: "2026-11-02T03:00:00Z", jumlah_baris: 3000 },
    distribusi: { total: 1, aktif: 1, sudah_unduh: 0, belum_unduh: 1 }, unduhan_30_hari: 0, pengguna_aktif: 3,
  });
  rekapAPI.perDivisi.mockResolvedValue(paginator([{
    id: "d1", divisi: { id: "dv1", nama: "DIVISI HUKUM" }, paket_kolom: { id: "p1", jumlah_kolom: 18 }, mode: "recurring",
    status_efektif: "aktif", berlaku_sampai: "2026-11-09T03:00:00Z", jumlah_unduhan: 0, pengunduh_terakhir: null, unduhan_terakhir_pada: null,
  }]));
  datasetAPI.fetchAll.mockResolvedValue(paginator([{ id: "ds1", judul: "Data Pegawai Oktober 2026", periode: "2026-10" }]));
});

describe("aksesibilitas layar inti (NFR-A01, axe-core WCAG 2.1 AA)", () => {
  it("Login (halaman lengkap dengan AuthLayout)", async () => {
    const { container } = render(
      <MemoryRouter initialEntries={["/login"]}>
        <Routes>
          <Route element={<AuthLayout />}>
            <Route path="/login" element={<Login />} />
          </Route>
        </Routes>
      </MemoryRouter>
    );
    expect(await pelanggaran(container)).toEqual([]);
  });

  it("Ganti Password", async () => {
    const { container } = render(
      <MemoryRouter>
        <Routes>
          <Route element={<Outlet context={{ user: { ...pic, must_change_password: true }, setUser: vi.fn() }} />}>
            <Route path="/" element={<GantiPassword />} />
          </Route>
        </Routes>
      </MemoryRouter>
    );
    expect(await pelanggaran(container)).toEqual([]);
  });

  it("layout utama + Data Saya + modal pernyataan & unduh", async () => {
    const { container } = dalamLayout(pic, <DataSaya />);
    fireEvent.click(await screen.findByRole("button", { name: "Unduh" }));
    await screen.findByLabelText("Tujuan penggunaan data");

    expect(screen.getByRole("navigation", { name: "Menu utama" })).toBeInTheDocument();
    expect(screen.getByRole("main")).toBeInTheDocument();
    expect(await pelanggaran(container)).toEqual([]);
  });

  it("Unggah Dataset", async () => {
    const { container } = dalamLayout(admin, <DatasetUnggah />);
    await screen.findByRole("heading", { level: 2 });
    fireEvent.change(screen.getByLabelText("pilih file"), { target: { files: [new File(["x"], "pegawai.xlsx")] } });
    await screen.findByText("pegawai.xlsx");
    fireEvent.click(screen.getByRole("button", { name: "Ubah judul" }));
    await screen.findByLabelText("Judul dataset");
    expect(await pelanggaran(container)).toEqual([]);
  });

  it("Audit Log (tabel, filter, detail)", async () => {
    const { container } = dalamLayout(admin, <AuditLog />);
    fireEvent.click(await screen.findByRole("button", { name: /\d{2}[.:]\d{2}/ }));
    await screen.findByRole("dialog");
    expect(await pelanggaran(container)).toEqual([]);
  });

  it("Dashboard Admin HR (kartu angka & aktivitas terakhir)", async () => {
    kolomAPI.fetchAll.mockResolvedValue([{ klasifikasi_ditinjau: false }]);
    rekapAPI.beranda.mockResolvedValue({
      statistik: { dataset_terbit: 1, divisi_berakses: 1, contoh_divisi: ["DIVISI HUKUM"], unduhan_7_hari: 1 },
      aktivitas: [{
        id: 1, created_at: "2026-11-05T03:00:00Z", action: "data_diunduh",
        pelaku: { id: 3, nama: "PIC Uji", peran: "pic_divisi", divisi: "DIVISI HUKUM" },
        objek: { jenis: "unduhan", id: "u1", label: "Data Pegawai Oktober 2026", dataset_id: "ds1" },
      }],
    });
    const { container } = dalamLayout(admin, <Beranda />);
    await screen.findByRole("region", { name: "Aktivitas terakhir" });
    expect(await pelanggaran(container)).toEqual([]);
  });

  it("Akses Divisi Admin HR: tabel dan daftar field", async () => {
    pemberianAksesAPI.fetchAll.mockResolvedValue(paginator([{
      id: "a1", mode: "recurring", status: "aktif", bisa_diaktifkan: false, dataset: null, alasan_cabut: null,
      divisi: { id: "dv1", nama: "DIVISI HUKUM", is_active: true }, paket_kolom: { id: "p1", jumlah_kolom: 2 },
      masa_berlaku: { status: "aktif", sisa_hari: 5, berlaku_sampai: "2026-11-09T03:00:00Z" },
    }]));
    pemberianAksesAPI.fetchKolom.mockResolvedValue([{ id: 1, kode: "nip", nama: "NIP", klasifikasi: "pribadi", kategori: "identitas_organisasi", is_active: true }]);
    divisiAPI.fetchAll.mockResolvedValue([]);
    const { container } = dalamLayout(admin, <PemberianAkses />, "/pemberian-akses");
    await screen.findByRole("navigation", { name: "Akses Divisi" });
    fireEvent.click(await screen.findByRole("button", { name: /2 kolom/ }));
    await screen.findByText("NIP");
    expect(await pelanggaran(container)).toEqual([]);
  });

  it("Form tambah Akses Divisi: dropdown divisi terbuka dan salin paket", async () => {
    pemberianAksesAPI.fetchAll.mockResolvedValue(paginator([{
      id: "a1", mode: "recurring", status: "aktif", divisi: { id: "dv1", nama: "DIVISI HUKUM", is_active: true }, paket_kolom: { id: "p1", jumlah_kolom: 2 },
    }]));
    kolomAPI.fetchAll.mockResolvedValue([
      { id: 1, nama: "NIP", klasifikasi: "pribadi", kategori: "identitas_organisasi", is_active: true },
      { id: 2, nama: "No KTP", klasifikasi: "sensitif", kategori: "data_pribadi", is_active: true },
      { id: 3, nama: "Organisasi 1", klasifikasi: "umum", kategori: "struktur_organisasi", is_active: true },
    ]);
    divisiAPI.fetchAll.mockResolvedValue([{ id: "dv2", nama: "DIVISI KEUANGAN", kode: "KEU", is_active: true }]);
    datasetAPI.fetchAll.mockResolvedValue(paginator([]));
    const { container } = dalamLayout(admin, <PemberianAksesForm />, "/pemberian-akses/baru");

    fireEvent.click(await screen.findByRole("button", { name: /Nama Divisi/ }));
    await screen.findByRole("checkbox", { name: /DIVISI KEUANGAN/ });
    expect(await pelanggaran(container)).toEqual([]);

    fireEvent.click(screen.getByRole("button", { name: "Salin paket kolom dari divisi lain" }));
    await screen.findByRole("dialog", { name: "Salin Paket Kolom" });
    expect(await pelanggaran(container)).toEqual([]);
  });

  it("Unggah Tahap 2: kartu keputusan kolom", async () => {
    kolomAPI.fetchAll.mockResolvedValue([{ id: 9, nama: "Tanggal Masuk", klasifikasi: "umum", is_active: true }]);
    const dataset = {
      nama_file_asli: "pegawai.xlsx",
      kolom_hilang: [{ kode: "golongan", nama: "Golongan" }],
      pemetaan: [
        { posisi: 1, header_asli: "NIP", status_pemetaan: "dikenal", master_kolom: { id: 1, nama: "NIP", klasifikasi: "pribadi" } },
        { posisi: 2, header_asli: "Nomor BPJS", status_pemetaan: "baru", master_kolom: null },
        { posisi: 3, header_asli: "Tgl Masuk", status_pemetaan: "baru", master_kolom: null },
      ],
    };
    const { container } = render(<><PenandaTahap aktif={2} /><TahapValidasiKolom dataset={dataset} sibuk={false} mengimpor={false} onImpor={vi.fn()} onKembali={vi.fn()} /></>);
    fireEvent.change(await screen.findByLabelText("Tindakan", { selector: "#aksi-2" }), { target: { value: "kolom_baru" } });
    fireEvent.change(screen.getByLabelText("Tindakan", { selector: "#aksi-3" }), { target: { value: "alias" } });
    await screen.findByLabelText("Nama resmi kolom");
    fireEvent.click(screen.getByText(/kolom lainnya/));
    expect(await pelanggaran(container)).toEqual([]);
  });

  it("Unggah Tahap 3: sebelum dan sesudah terbit", async () => {
    const dataset = {
      nama_file_asli: "pegawai.xlsx", jumlah_baris: 3000,
      pemetaan: [{ posisi: 1, header_asli: "NIP", status_pemetaan: "dikenal", master_kolom: { id: 1, kode: "nip", nama: "NIP", klasifikasi: "pribadi" } }],
      ringkasan_validasi: {
        jumlah_baris: 3000, baris_kosong_dilewati: 1, nip_kosong: { jumlah: 1, baris: [5] }, nip_duplikat: { jumlah: 0, contoh: [] },
        tanggal_tidak_valid: {}, angka_presisi_hilang: {},
      },
    };
    const tampil = (sudahTerbit) => render(
      <MemoryRouter><PenandaTahap aktif={3} /><TahapSelesai dataset={dataset} sudahTerbit={sudahTerbit} sibuk={false} namaKolom={{ nip: "NIP" }} onTerbitkan={vi.fn()} onBatalkan={vi.fn()} onLihatDetail={vi.fn()} /></MemoryRouter>
    );

    const sebelum = tampil(false);
    expect(await pelanggaran(sebelum.container)).toEqual([]);
    sebelum.unmount();

    const sesudah = tampil(true);
    expect(await pelanggaran(sesudah.container)).toEqual([]);
  });

  it("Master Divisi: modal tambah terbuka", async () => {
    divisiAPI.fetchAll.mockResolvedValue([{ id: "dv1", kode: "AKT", nama: "DIVISI AKUNTANSI", is_active: true }]);
    const { container } = dalamLayout(admin, <Divisi />, "/divisi");
    fireEvent.click(await screen.findByRole("button", { name: "Tambah Divisi" }));
    await screen.findByLabelText("Nama Divisi");
    expect(await pelanggaran(container)).toEqual([]);
  });

  it("Master Divisi: tabel dalam kotak bergulir", async () => {
    divisiAPI.fetchAll.mockResolvedValue([{ id: "dv1", kode: "AKT", nama: "DIVISI AKUNTANSI", is_active: true }]);
    const { container } = dalamLayout(admin, <Divisi />, "/divisi");
    await screen.findByRole("region", { name: "Daftar divisi" });
    expect(await pelanggaran(container)).toEqual([]);
  });

  it("Rekap (tab & tabel)", async () => {
    const { container } = dalamLayout(admin, <Rekap />);
    await screen.findByRole("link", { name: "DIVISI HUKUM" });
    expect(await pelanggaran(container)).toEqual([]);
  });

  it("Dashboard PIC (kartu data terbaru, pintasan, panduan, penjelasan istilah terbuka)", async () => {
    const jam = (n) => new Date(Date.now() + n * 3600 * 1000).toISOString();
    dataSayaAPI.fetchAll.mockResolvedValue([{
      id: "d1", status_efektif: "aktif", dataset: { id: "ds1", judul: "Data Pegawai Oktober 2026", periode: "2026-10" },
      tersedia_pada: jam(-24), berlaku_sampai: jam(100), jumlah_kolom: 12, jumlah_unduhan_divisi: 0,
    }]);
    const { container } = dalamLayout(pic, <Beranda />);
    await screen.findByRole("button", { name: "Unduh sekarang" });
    fireEvent.click(screen.getByRole("button", { name: "Masa unduh" }));
    expect(await pelanggaran(container)).toEqual([]);
  });

  it("Bantuan (cara pakai, istilah, tanya-jawab)", async () => {
    const { container } = dalamLayout(pic, <Bantuan />, "/bantuan");
    await screen.findByRole("heading", { name: "Arti istilah" });
    expect(await pelanggaran(container)).toEqual([]);
  });
});
