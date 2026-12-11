import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { MemoryRouter, Outlet, Route, Routes } from "react-router-dom";
import { pemberianAksesAPI } from "../services/pemberianAksesAPI";
import { kolomAPI } from "../services/kolomAPI";
import { divisiAPI } from "../services/divisiAPI";
import { datasetAPI } from "../services/datasetAPI";
import PemberianAkses from "../pages/PemberianAkses";
import PemberianAksesForm from "../pages/PemberianAksesForm";

vi.mock("../services/pemberianAksesAPI", () => ({
  pemberianAksesAPI: { fetchAll: vi.fn(), create: vi.fn(), cabut: vi.fn(), aktifkanKembali: vi.fn(), fetchDistribusi: vi.fn(), fetchKolom: vi.fn(), fetchById: vi.fn(), ubahKolom: vi.fn(),
    // v2: pratinjau filter & dampak (FR-131, FR-162)
    pratinjauFilter: vi.fn(() => Promise.resolve({ dataset: null, jumlah_baris: null, total_baris: null })), pratinjauUbah: vi.fn(() => Promise.reject(new Error("tidak diuji"))) },
}));
vi.mock("../services/kolomAPI", () => ({ kolomAPI: { fetchAll: vi.fn(), nilai: vi.fn(() => Promise.resolve([])) } }));
vi.mock("../services/divisiAPI", () => ({ divisiAPI: { fetchAll: vi.fn() } }));
vi.mock("../services/datasetAPI", () => ({ datasetAPI: { fetchAll: vi.fn() } }));

const admin = { id: 1, name: "Admin Uji", role: "admin_hr" };
const pimpinan = { id: 2, name: "Pimpinan Uji", role: "pimpinan" };

const paginator = (data) => ({ data, current_page: 1, last_page: 1, from: 1, to: data.length, total: data.length });
const axiosError = (status, data) => Object.assign(new Error("gagal"), { response: { status, data } });

const divisi = [
  { id: "dv1", kode: "KOMKORP", nama: "DIVISI KOMUNIKASI KORPORAT", is_active: true },
  { id: "dv2", kode: "KEU", nama: "DIVISI KEUANGAN", is_active: true },
  { id: "dv3", kode: "LAMA", nama: "DIVISI LAMA", is_active: false },
];
const kolom = [
  { id: 1, nama: "NIP", klasifikasi: "pribadi", kategori: "identitas_organisasi", is_active: true },
  { id: 2, nama: "No KTP", klasifikasi: "sensitif", kategori: "data_pribadi", is_active: true },
  { id: 9, nama: "Kota Lama", klasifikasi: "pribadi", kategori: "alamat_kontak", is_active: false },
];
const pemberian = (atribut = {}) => ({
  id: "pa1", mode: "recurring", status: "aktif",
  divisi: { id: "dv1", nama: "DIVISI KOMUNIKASI KORPORAT", is_active: true },
  paket_kolom: { id: "p1", jumlah_kolom: 18 }, dataset: null, catatan: "Nota dinas 12/2026", dicabut_pada: null, alasan_cabut: null,
  masa_berlaku: { status: "aktif", sisa_hari: 5, berlaku_sampai: "2026-11-09T03:00:00Z" }, bisa_diaktifkan: false,
  ...atribut,
});

const renderDi = (user, awal = "/pemberian-akses") =>
  render(
    <MemoryRouter initialEntries={[awal]}>
      <Routes>
        <Route element={<Outlet context={{ user }} />}>
          <Route path="/pemberian-akses" element={<PemberianAkses />} />
          <Route path="/pemberian-akses/baru" element={<PemberianAksesForm />} />
          <Route path="/pemberian-akses/:id/ubah" element={<PemberianAksesForm />} />
        </Route>
      </Routes>
    </MemoryRouter>
  );

beforeEach(() => {
  vi.clearAllMocks();
  pemberianAksesAPI.fetchAll.mockResolvedValue(paginator([pemberian()]));
  pemberianAksesAPI.fetchDistribusi.mockResolvedValue(paginator([]));
  divisiAPI.fetchAll.mockResolvedValue(divisi);
  kolomAPI.fetchAll.mockResolvedValue(kolom);
  datasetAPI.fetchAll.mockResolvedValue(paginator([{ id: "ds1", judul: "Data Pegawai Oktober 2026", periode: "2026-10" }]));
});

describe("daftar akses divisi", () => {
  it("menampilkan akses aktif, lalu nonaktifkan dengan alasan wajib", async () => {
    pemberianAksesAPI.cabut.mockResolvedValue({ ...pemberian({ status: "dicabut" }), distribusi_dicabut: 1 });
    renderDi(admin);

    const baris = (await screen.findByText("DIVISI KOMUNIKASI KORPORAT", { selector: "td p" })).closest("tr");
    expect(within(baris).getByText("Otomatis tiap bulan")).toBeInTheDocument();
    expect(within(baris).getByText("Berlaku sampai dicabut")).toBeInTheDocument();
    expect(within(baris).getByText("Dataset terbaru: sisa 5 hari")).toBeInTheDocument();
    expect(pemberianAksesAPI.fetchAll).toHaveBeenCalledWith(expect.objectContaining({ status: "aktif" }));

    fireEvent.click(within(baris).getByRole("button", { name: "Nonaktifkan DIVISI KOMUNIKASI KORPORAT" }));
    const dialog = within(screen.getByRole("dialog", { name: "Nonaktifkan Akses" }));
    expect(dialog.getByRole("button", { name: "Nonaktifkan" })).toBeDisabled();
    fireEvent.change(dialog.getByLabelText("Alasan"), { target: { value: "Divisi sudah dilebur ke divisi lain." } });
    fireEvent.click(dialog.getByRole("button", { name: "Nonaktifkan" }));

    expect(await screen.findByText(/Akses DIVISI KOMUNIKASI KORPORAT dinonaktifkan \(1 distribusi aktif ikut dicabut\)/)).toBeInTheDocument();
    expect(pemberianAksesAPI.cabut).toHaveBeenCalledWith("pa1", "Divisi sudah dilebur ke divisi lain.");
    await waitFor(() => expect(pemberianAksesAPI.fetchAll).toHaveBeenCalledTimes(2));
  });

  it("tab distribusi memakai filter status efektif", async () => {
    // Admin HR memilih tab di halaman ini; pilihan tersimpan di URL (?tab=distribusi)
    renderDi(admin);
    const tab = within(await screen.findByRole("navigation", { name: "Akses Divisi" }));
    expect(tab.getByRole("link", { name: "Daftar Akses" })).toHaveAttribute("aria-current", "page");
    fireEvent.click(tab.getByRole("link", { name: "Distribusi" }));
    expect(tab.getByRole("link", { name: "Distribusi" })).toHaveAttribute("aria-current", "page");

    await waitFor(() => expect(pemberianAksesAPI.fetchDistribusi).toHaveBeenCalledWith({ divisi_id: "", status_efektif: "", page: 1 }));

    fireEvent.change(screen.getByLabelText("Filter status"), { target: { value: "kedaluwarsa" } });
    await waitFor(() => expect(pemberianAksesAPI.fetchDistribusi).toHaveBeenLastCalledWith({ divisi_id: "", status_efektif: "kedaluwarsa", page: 1 }));
  });

  it("klik Paket Kolom menampilkan daftar field", async () => {
    pemberianAksesAPI.fetchKolom.mockResolvedValue([
      { id: 1, kode: "nip", nama: "NIP", klasifikasi: "pribadi", kategori: "identitas_organisasi", is_active: true },
      { id: 2, kode: "kota", nama: "Kota", klasifikasi: "pribadi", kategori: "alamat_kontak", is_active: false },
    ]);
    renderDi(admin);

    fireEvent.click(await screen.findByRole("button", { name: "18 kolom, lihat daftar kolom DIVISI KOMUNIKASI KORPORAT" }));

    const dialog = within(await screen.findByRole("dialog", { name: "Paket Kolom DIVISI KOMUNIKASI KORPORAT" }));
    expect(await dialog.findByText("NIP")).toBeInTheDocument();
    expect(dialog.getByText("Kolom nonaktif, tidak ikut diunduh")).toBeInTheDocument();
    expect(dialog.getAllByRole("heading", { level: 4 }).map((h) => h.textContent)).toEqual(["Alamat & Kontak", "Identitas & Organisasi Dasar"]);
    expect(pemberianAksesAPI.fetchKolom).toHaveBeenCalledWith("pa1");
  });

  it.each([
    [{ mode: "recurring", masa_berlaku: null }, ["Berlaku sampai dicabut", "Belum ada dataset terbit"]],
    [{ mode: "recurring", masa_berlaku: { status: "kedaluwarsa", sisa_hari: 0 } }, ["Berlaku sampai dicabut", "Dataset terbaru: kedaluwarsa"]],
    [{ mode: "sekali", masa_berlaku: { status: "aktif", sisa_hari: 3 } }, ["Sisa 3 hari"]],
    [{ mode: "sekali", status: "selesai", masa_berlaku: { status: "kedaluwarsa", sisa_hari: 0 } }, ["Kedaluwarsa"]],
    [{ mode: "sekali", status: "selesai", masa_berlaku: { status: "dicabut", sisa_hari: 0 } }, ["Dataset ditarik"]],
  ])("masa berlaku %#", async (atribut, teks) => {
    pemberianAksesAPI.fetchAll.mockResolvedValue(paginator([pemberian(atribut)]));
    renderDi(admin);

    const baris = (await screen.findByText("DIVISI KOMUNIKASI KORPORAT", { selector: "td p" })).closest("tr");
    teks.forEach((x) => expect(within(baris).getByText(x)).toBeInTheDocument());
  });

  it("aktifkan kembali hanya tampil bila memungkinkan, dan wajib alasan", async () => {
    pemberianAksesAPI.fetchAll.mockResolvedValue(paginator([
      pemberian({ status: "dicabut", alasan_cabut: "Sementara dihentikan dulu.", bisa_diaktifkan: true }),
      pemberian({ id: "pa2", status: "dicabut", divisi: { id: "dv2", nama: "DIVISI KEUANGAN", is_active: true } }),
    ]));
    pemberianAksesAPI.aktifkanKembali.mockResolvedValue({ id: "baru" });
    renderDi(admin);

    await screen.findAllByText("Nonaktif");
    expect(screen.queryByRole("button", { name: "Aktifkan Kembali DIVISI KEUANGAN" })).not.toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: "Aktifkan Kembali DIVISI KOMUNIKASI KORPORAT" }));
    const dialog = within(screen.getByRole("dialog", { name: "Aktifkan Kembali Akses" }));
    fireEvent.change(dialog.getByLabelText("Alasan"), { target: { value: "Divisi kembali membutuhkan data." } });
    fireEvent.click(dialog.getByRole("button", { name: "Aktifkan Kembali" }));

    expect(await screen.findByText("Akses DIVISI KOMUNIKASI KORPORAT diaktifkan kembali.")).toBeInTheDocument();
    expect(pemberianAksesAPI.aktifkanKembali).toHaveBeenCalledWith("pa1", "Divisi kembali membutuhkan data.");
  });

  it("Pimpinan hanya melihat: tanpa tombol tambah, nonaktifkan, dan aktifkan kembali", async () => {
    pemberianAksesAPI.fetchAll.mockResolvedValue(paginator([pemberian(), pemberian({ id: "pa2", status: "dicabut", bisa_diaktifkan: true })]));

    renderDi(pimpinan);
    // Pimpinan memilih Distribusi lewat tab bagian di layout, jadi tidak dobel
    await screen.findAllByText("DIVISI KOMUNIKASI KORPORAT", { selector: "td p" });
    expect(screen.queryByRole("navigation", { name: "Akses Divisi" })).not.toBeInTheDocument();

    expect(screen.queryByRole("button", { name: /^Nonaktifkan/ })).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /^Aktifkan Kembali/ })).not.toBeInTheDocument();
    expect(screen.queryByRole("link", { name: "Tambah Akses" })).not.toBeInTheDocument();
    // Tetap bisa melihat isi paket
    expect(screen.getAllByRole("button", { name: /18 kolom/ })).toHaveLength(2);
  });
});

describe("form tambah akses divisi", () => {
  const pilihDivisi = async (...nama) => {
    fireEvent.click(await screen.findByRole("button", { name: /Nama Divisi/ }));
    nama.forEach((n) => fireEvent.click(screen.getByRole("checkbox", { name: new RegExp(`^${n}`) })));
    fireEvent.keyDown(document, { key: "Escape" });
  };

  it("divisi & mode sejajar, hanya kolom dan divisi aktif yang bisa dipilih, recurring tanpa dataset", async () => {
    pemberianAksesAPI.create.mockResolvedValue({ dibuat: [
      { id: "a", divisi_id: "dv1", distribusi: { id: "x", berlaku_sampai: "2026-11-11T08:00:00Z" } },
      { id: "b", divisi_id: "dv2", distribusi: null },
    ] });
    renderDi(admin, "/pemberian-akses/baru");

    expect(await screen.findByRole("heading", { name: "Tambah Akses Divisi" })).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: /Nama Divisi/ }));
    expect(screen.queryByRole("checkbox", { name: /DIVISI LAMA/ })).not.toBeInTheDocument();
    fireEvent.keyDown(document, { key: "Escape" });
    expect(screen.getByRole("button", { name: /Nama Divisi/ })).toHaveFocus();

    await pilihDivisi("DIVISI KOMUNIKASI KORPORAT", "DIVISI KEUANGAN");
    expect(screen.getByRole("button", { name: /2 divisi dipilih/ })).toBeInTheDocument();
    expect(screen.queryByRole("checkbox", { name: "Kota Lama" })).not.toBeInTheDocument();

    // Sempat memilih sekali + dataset, lalu kembali ke recurring: dataset tidak ikut terkirim
    fireEvent.change(screen.getByLabelText("Cara berbagi"), { target: { value: "sekali" } });
    fireEvent.change(screen.getByLabelText("Dataset"), { target: { value: "ds1" } });
    fireEvent.change(screen.getByLabelText("Cara berbagi"), { target: { value: "recurring" } });
    fireEvent.click(screen.getByRole("checkbox", { name: "No KTP" }));
    fireEvent.click(screen.getByRole("checkbox", { name: "NIP" }));
    fireEvent.change(screen.getByLabelText("Catatan (opsional)"), { target: { value: "Nota dinas 12/2026" } });
    fireEvent.click(screen.getByRole("button", { name: "Tambah Akses ke 2 Divisi" }));

    expect(await screen.findByText("Akses diberikan ke 2 divisi; 1 divisi langsung bisa mengunduh dataset terbit.")).toBeInTheDocument();
    // Kolom dikirim urut daftar, bukan urut klik
    expect(pemberianAksesAPI.create).toHaveBeenCalledWith({
      kolom_ids: [1, 2], divisi_ids: ["dv1", "dv2"], mode: "recurring", dataset_id: null, catatan: "Nota dinas 12/2026",
      samarkan_ids: [], filter_baris: null,
    });
  });

  it("panel divisi: cari, jumlah terpilih, pilih semua, kosongkan, nama dan kode satu baris, tutup saat klik di luar", async () => {
    renderDi(admin, "/pemberian-akses/baru");

    const tombol = await screen.findByRole("button", { name: /Nama Divisi/ });
    fireEvent.click(tombol);
    const panel = within(screen.getByRole("searchbox", { name: /Cari nama atau kode/ }).parentElement);
    expect(panel.getByText("0 dari 2 dipilih")).toBeInTheDocument();
    expect(screen.getByRole("checkbox", { name: /DIVISI KEUANGAN/ }).closest("label")).toHaveTextContent("DIVISI KEUANGAN· KEU");

    fireEvent.click(screen.getByRole("button", { name: "Pilih semua" }));
    expect(panel.getByText("2 dari 2 dipilih")).toBeInTheDocument();
    expect(tombol).toHaveTextContent("2 divisi dipilih");

    // Pilih semua dan Kosongkan hanya berlaku untuk hasil pencarian
    fireEvent.change(screen.getByRole("searchbox", { name: /Cari nama atau kode/ }), { target: { value: "keu" } });
    expect(screen.getAllByRole("checkbox", { name: /^DIVISI/ })).toHaveLength(1);
    fireEvent.click(screen.getByRole("button", { name: "Kosongkan" }));
    expect(panel.getByText("1 dari 2 dipilih")).toBeInTheDocument();
    expect(tombol).toHaveTextContent("DIVISI KOMUNIKASI KORPORAT");

    fireEvent.mouseDown(document.body);
    expect(screen.queryByRole("searchbox", { name: /Cari nama atau kode/ })).not.toBeInTheDocument();
    expect(tombol).toHaveAttribute("aria-expanded", "false");
  });

  it("checklist per kategori dengan legenda, titik punya teks dan tooltip", async () => {
    renderDi(admin, "/pemberian-akses/baru");

    const nip = await screen.findByRole("checkbox", { name: "NIP" });
    // v2: form juga punya fieldset Syarat baris, jadi kelompok kategori dicari di dalam daftar field
    expect(within(screen.getByRole("region", { name: "Daftar kolom" })).getAllByRole("group").map((g) => g.firstChild.textContent))
      .toEqual(["Data Pribadi", "Identitas & Organisasi Dasar"]);
    expect(screen.getByRole("group", { name: "Data Pribadi" })).toContainElement(screen.getByRole("checkbox", { name: "No KTP" }));
    expect(within(screen.getByRole("list", { name: "Keterangan warna tingkat sensitivitas" })).getAllByRole("listitem").map((l) => l.textContent))
      .toEqual(["Rendah", "Sedang", "Tinggi"]);

    expect(nip).toHaveAccessibleDescription("Sensitivitas Sedang");
    expect(screen.getByRole("checkbox", { name: "No KTP" })).toHaveAccessibleDescription("Sensitivitas Tinggi");
    expect(screen.getAllByTitle("Sensitivitas Sedang")).toHaveLength(1);
  });

  it("daftar field: kotak bergulir, cari menyembunyikan kategori kosong, jumlah terpilih tidak berubah", async () => {
    renderDi(admin, "/pemberian-akses/baru");

    await screen.findByRole("checkbox", { name: "NIP" });
    expect(screen.getByRole("region", { name: "Daftar kolom" })).toHaveClass("max-h-[450px]", "overflow-y-auto");
    // Kolom nonaktif tidak ikut, jadi total 2
    expect(screen.getByText("0 dari 2 dipilih")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("checkbox", { name: "No KTP" }));
    expect(screen.getByText("1 dari 2 dipilih")).toBeInTheDocument();

    const cari = screen.getByRole("searchbox", { name: "Cari kolom…" });
    fireEvent.change(cari, { target: { value: "ni" } });
    expect(within(screen.getByRole("region", { name: "Daftar kolom" })).getAllByRole("checkbox").map((c) => c.closest("label").textContent)).toEqual(["NIP"]);
    expect(screen.queryByRole("group", { name: "Data Pribadi" })).not.toBeInTheDocument();
    expect(screen.getByRole("group", { name: "Identitas & Organisasi Dasar" })).toBeInTheDocument();
    // Pilihan yang sedang tersaring tetap terhitung
    expect(screen.getByText("1 dari 2 dipilih")).toBeInTheDocument();

    fireEvent.change(cari, { target: { value: "tidak ada" } });
    expect(screen.getByText("Tidak ada yang cocok.")).toBeInTheDocument();
  });

  it("Enter di kotak cari tidak menyimpan form", async () => {
    renderDi(admin, "/pemberian-akses/baru");
    const cariField = await screen.findByRole("searchbox", { name: "Cari kolom…" });
    expect(fireEvent.keyDown(cariField, { key: "Enter" })).toBe(false);

    fireEvent.click(screen.getByRole("button", { name: /Nama Divisi/ }));
    expect(fireEvent.keyDown(screen.getByRole("searchbox", { name: /Cari nama atau kode/ }), { key: "Enter" })).toBe(false);
  });

  it("salin paket dari divisi lain mengganti pilihan, tanpa kolom nonaktif", async () => {
    pemberianAksesAPI.fetchKolom.mockResolvedValue([
      { id: 2, nama: "No KTP", is_active: true }, { id: 9, nama: "Kota Lama", is_active: false },
    ]);
    renderDi(admin, "/pemberian-akses/baru");
    fireEvent.click(await screen.findByRole("checkbox", { name: "NIP" }));

    fireEvent.click(screen.getByRole("button", { name: "Salin paket kolom dari divisi lain" }));
    const dialog = within(await screen.findByRole("dialog", { name: "Salin Paket Kolom" }));
    fireEvent.change(dialog.getByLabelText("Akses sumber"), { target: { value: "pa1" } });
    fireEvent.click(dialog.getByRole("button", { name: "Salin" }));

    await waitFor(() => expect(screen.getByRole("checkbox", { name: "No KTP" })).toBeChecked());
    expect(screen.getByRole("checkbox", { name: "NIP" })).not.toBeChecked();
    expect(pemberianAksesAPI.fetchKolom).toHaveBeenCalledWith("pa1");
  });

  it("sekali: wajib memilih dataset terbit", async () => {
    pemberianAksesAPI.create.mockResolvedValue({ dibuat: [{ id: "a", divisi_id: "dv2", distribusi: { id: "x" } }] });
    renderDi(admin, "/pemberian-akses/baru");

    await pilihDivisi("DIVISI KEUANGAN");
    fireEvent.click(screen.getByRole("checkbox", { name: "NIP" }));
    fireEvent.change(screen.getByLabelText("Cara berbagi"), { target: { value: "sekali" } });
    expect(screen.getByRole("button", { name: "Tambah Akses ke 1 Divisi" })).toBeDisabled();

    fireEvent.change(screen.getByLabelText("Dataset"), { target: { value: "ds1" } });
    fireEvent.click(screen.getByRole("button", { name: "Tambah Akses ke 1 Divisi" }));

    await waitFor(() => expect(pemberianAksesAPI.create).toHaveBeenCalledWith(expect.objectContaining({ mode: "sekali", dataset_id: "ds1" })));
    expect(datasetAPI.fetchAll).toHaveBeenCalledWith({ status: "terbit", per_page: 100 });
  });

  it("tanpa kolom aktif atau tanpa divisi tidak bisa disimpan", async () => {
    renderDi(admin, "/pemberian-akses/baru");
    await pilihDivisi("DIVISI KEUANGAN");

    expect(screen.getByRole("button", { name: "Tambah Akses ke 1 Divisi" })).toBeDisabled();
  });

  it("409 AKSES_SUDAH_ADA: menyebut divisi bermasalah dan tidak pindah halaman", async () => {
    pemberianAksesAPI.create.mockRejectedValue(axiosError(409, {
      code: "AKSES_SUDAH_ADA", message: "Sebagian divisi sudah memiliki akses ini, sehingga tidak ada akses yang disimpan.",
      divisi_bermasalah: [{ id: "dv1", nama: "DIVISI KOMUNIKASI KORPORAT", alasan: "recurring_aktif" }],
    }));
    renderDi(admin, "/pemberian-akses/baru");

    await pilihDivisi("DIVISI KOMUNIKASI KORPORAT");
    fireEvent.click(screen.getByRole("checkbox", { name: "NIP" }));
    fireEvent.click(screen.getByRole("button", { name: "Tambah Akses ke 1 Divisi" }));

    expect(await screen.findByText(/sudah memiliki akses ini/)).toBeInTheDocument();
    expect(screen.getByText("DIVISI KOMUNIKASI KORPORAT sudah menerima data otomatis tiap bulan.")).toBeInTheDocument();
    expect(screen.getByText("Kode: AKSES_SUDAH_ADA")).toBeInTheDocument();
    expect(screen.getByRole("heading", { name: "Tambah Akses Divisi" })).toBeInTheDocument();
  });
});

describe("form ubah akses divisi", () => {
  beforeEach(() => {
    pemberianAksesAPI.fetchById.mockResolvedValue(pemberian());
    pemberianAksesAPI.fetchKolom.mockResolvedValue([{ id: 1, nama: "NIP", is_active: true }, { id: 9, nama: "Kota Lama", is_active: false }]);
  });

  it("divisi & mode terkunci, simpan lewat konfirmasi dan hanya mengirim paket & catatan", async () => {
    pemberianAksesAPI.ubahKolom.mockResolvedValue(pemberian());
    pemberianAksesAPI.pratinjauUbah.mockResolvedValueOnce({
      kolom_ditambah: [{ kode: "no_ktp", nama: "No KTP", klasifikasi: "sensitif" }], kolom_dihapus: [], sensitif_ditambah: 1,
      samaran_dibuka: [], samaran_ditambah: [], filter_berubah: false, jumlah_baris: null, distribusi_aktif: 1, jumlah_pic: 2,
    });
    renderDi(admin, "/pemberian-akses/pa1/ubah");

    expect(await screen.findByRole("heading", { name: "Ubah Akses Divisi" })).toBeInTheDocument();
    expect(screen.getByLabelText("Nama Divisi")).toBeDisabled();
    expect(screen.getByLabelText("Nama Divisi")).toHaveValue("DIVISI KOMUNIKASI KORPORAT");
    expect(screen.getByLabelText("Cara berbagi")).toBeDisabled();
    expect(within(screen.getByRole("region", { name: "Daftar kolom" })).getByRole("checkbox", { name: /Kota Lama/ })).toBeChecked();

    fireEvent.click(screen.getByRole("checkbox", { name: "No KTP" }));
    fireEvent.click(screen.getByRole("button", { name: "Simpan Perubahan" }));

    // v2 (FR-162): dialog konfirmasi memuat pratinjau dampak dari server
    const dialog = within(await screen.findByRole("dialog", { name: "Simpan Perubahan Paket Kolom" }));
    expect(dialog.getByText("Kolom ditambah: No KTP")).toBeInTheDocument();
    expect(dialog.getByText("1 kolom berklasifikasi Tinggi ditambahkan.")).toBeInTheDocument();
    expect(dialog.getByText("Berlaku pada 1 akses aktif untuk 2 PIC.")).toBeInTheDocument();
    expect(dialog.getByText(/hanya berlaku untuk unduhan berikutnya DIVISI KOMUNIKASI KORPORAT/)).toBeInTheDocument();
    expect(pemberianAksesAPI.ubahKolom).not.toHaveBeenCalled();
    fireEvent.click(dialog.getByRole("button", { name: "Simpan Perubahan" }));

    expect(await screen.findByText("Paket kolom DIVISI KOMUNIKASI KORPORAT diperbarui. Berlaku pada unduhan berikutnya.")).toBeInTheDocument();
    expect(pemberianAksesAPI.ubahKolom).toHaveBeenCalledWith("pa1", { kolom_ids: [1, 2, 9], catatan: "Nota dinas 12/2026", samarkan_ids: [], filter_baris: null });
  });

  it("baris aktif punya tautan Ubah, Pimpinan tidak", async () => {
    const { unmount } = renderDi(admin);
    expect(await screen.findByRole("link", { name: "Ubah DIVISI KOMUNIKASI KORPORAT" })).toHaveAttribute("href", "/pemberian-akses/pa1/ubah");
    unmount();

    renderDi(pimpinan);
    await screen.findByText("DIVISI KOMUNIKASI KORPORAT", { selector: "td p" });
    expect(screen.queryByRole("link", { name: /^Ubah/ })).not.toBeInTheDocument();
  });
});
