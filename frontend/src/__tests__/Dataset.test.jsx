import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { MemoryRouter, Outlet, Route, Routes } from "react-router-dom";
import { datasetAPI } from "../services/datasetAPI";
import { kolomAPI } from "../services/kolomAPI";
import { pemberianAksesAPI } from "../services/pemberianAksesAPI";
import Dataset from "../pages/Dataset";
import DatasetUnggah from "../pages/DatasetUnggah";
import DatasetDetail from "../pages/DatasetDetail";

vi.mock("../services/datasetAPI", () => ({
  datasetAPI: {
    fetchAll: vi.fn(), fetchById: vi.fn(), unggah: vi.fn(), impor: vi.fn(), terbitkan: vi.fn(), batalkan: vi.fn(), tarik: vi.fn(),
  },
}));
vi.mock("../services/kolomAPI", () => ({ kolomAPI: { fetchAll: vi.fn() } }));
vi.mock("../services/pemberianAksesAPI", () => ({ pemberianAksesAPI: { fetchDistribusi: vi.fn() } }));

const admin = { id: 1, name: "Admin Uji", role: "admin_hr" };
const pimpinan = { id: 2, name: "Pimpinan Uji", role: "pimpinan" };

const master = (id, kode, nama, klasifikasi = "umum") => ({ id, kode, nama, klasifikasi });
const NIP = master(1, "nip", "NIP", "pribadi");
const LAHIR = master(2, "birth_date", "Birth date", "pribadi");
const MASUK = master(3, "tanggal_masuk", "Tanggal Masuk");

const dataset = (atribut = {}) => ({
  id: "d1", judul: "Data Pegawai Oktober 2026", periode: "2026-10", status: "draft",
  nama_file_asli: "pegawai.xlsx", ukuran_file: 2_840_211, jumlah_baris: null, jumlah_kolom_file: 4,
  pemetaan: [
    { posisi: 1, header_asli: "NIP", status_pemetaan: "dikenal", master_kolom: NIP },
    { posisi: 2, header_asli: "Birth date", status_pemetaan: "dikenal", master_kolom: LAHIR },
    { posisi: 3, header_asli: "Nomor BPJS", status_pemetaan: "baru", master_kolom: null },
    { posisi: 4, header_asli: "Tgl Masuk", status_pemetaan: "baru", master_kolom: null },
  ],
  kolom_hilang: [{ id: 3, kode: "tanggal_masuk", nama: "Tanggal Masuk" }],
  ringkasan_validasi: null,
  diunggah_oleh: { id: 1, name: "Admin Uji" }, diimpor_pada: null, diterbitkan_oleh: null, diterbitkan_pada: null,
  ditutup_oleh: null, ditutup_pada: null, alasan_tutup: null, created_at: "2026-11-02T03:00:00Z",
  ...atribut,
});

const ringkasan = {
  jumlah_baris: 3000, baris_kosong_dilewati: 1,
  nip_kosong: { jumlah: 1, baris: [57] },
  nip_duplikat: { jumlah: 2, contoh: [{ nip: "9X00001ZZ", baris: [2, 3] }] },
  tanggal_tidak_valid: { birth_date: { jumlah: 1, baris: [9] } },
  angka_presisi_hilang: {},
};
const datasetSiap = (atribut = {}) => dataset({
  status: "siap", jumlah_baris: 3000, ringkasan_validasi: ringkasan, diimpor_pada: "2026-11-02T03:05:00Z",
  pemetaan: [
    { posisi: 1, header_asli: "NIP", status_pemetaan: "dikenal", master_kolom: NIP },
    { posisi: 2, header_asli: "Birth date", status_pemetaan: "dikenal", master_kolom: LAHIR },
  ],
  kolom_hilang: [],
  ...atribut,
});

const paginator = (data) => ({ data, current_page: 1, last_page: 1, from: 1, to: data.length, total: data.length });

const renderDi = (user, awal) =>
  render(
    <MemoryRouter initialEntries={[awal]}>
      <Routes>
        <Route element={<Outlet context={{ user }} />}>
          <Route path="/dataset" element={<Dataset />} />
          <Route path="/dataset/unggah" element={<DatasetUnggah />} />
          <Route path="/dataset/:id" element={<DatasetDetail />} />
        </Route>
      </Routes>
    </MemoryRouter>
  );

const axiosError = (status, data) => Object.assign(new Error("gagal"), { response: { status, data } });

beforeEach(() => {
  vi.clearAllMocks();
  kolomAPI.fetchAll.mockResolvedValue([
    { ...NIP, is_active: true }, { ...LAHIR, is_active: true }, { ...MASUK, is_active: true },
    { id: 4, kode: "agama", nama: "Agama", klasifikasi: "sensitif", is_active: false },
  ]);
  pemberianAksesAPI.fetchDistribusi.mockResolvedValue(paginator([{
    id: "dist1", divisi: { id: "dv1", nama: "DIVISI KOMUNIKASI" }, paket_kolom: { id: "p1", jumlah_kolom: 18 },
    mode: "recurring", tersedia_pada: "2026-11-02T04:00:00Z", berlaku_sampai: "2026-11-09T04:00:00Z", status_efektif: "aktif", jumlah_unduhan: 0,
  }]));
});

describe("daftar dataset", () => {
  it("menampilkan periode & status, dan filter status mengirim query baru", async () => {
    datasetAPI.fetchAll.mockResolvedValue(paginator([datasetSiap()]));
    renderDi(admin, "/dataset");

    const baris = (await screen.findByText("Data Pegawai Oktober 2026")).closest("tr");
    expect(within(baris).getByText("Oktober 2026")).toBeInTheDocument();
    expect(within(baris).getByText("Siap terbit")).toBeInTheDocument();
    expect(within(baris).getByRole("link", { name: "Lanjutkan" })).toHaveAttribute("href", "/dataset/d1");

    fireEvent.change(screen.getByLabelText("Filter status"), { target: { value: "terbit" } });
    await waitFor(() => expect(datasetAPI.fetchAll).toHaveBeenLastCalledWith(expect.objectContaining({ status: "terbit", page: 1 })));
  });

  it("Pimpinan tidak melihat tombol unggah", async () => {
    datasetAPI.fetchAll.mockResolvedValue(paginator([datasetSiap()]));
    renderDi(pimpinan, "/dataset");

    expect(await screen.findByRole("link", { name: "Lihat" })).toBeInTheDocument();
    expect(screen.queryByRole("link", { name: "Unggah Data" })).not.toBeInTheDocument();
  });

  it("kosong: cukup teks singkat, tombol Unggah hanya di kanan atas", async () => {
    datasetAPI.fetchAll.mockResolvedValue(paginator([]));
    renderDi(admin, "/dataset");

    expect(await screen.findByText("Belum ada dataset")).toBeInTheDocument();
    expect(screen.getAllByRole("link", { name: "Unggah Data" })).toHaveLength(1);
  });
});

describe("unggah dataset", () => {
  const pilihFile = (nama = "pegawai.xlsx", ukuran = 10) => {
    const file = new File(["x".repeat(ukuran)], nama, { type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" });
    fireEvent.change(screen.getByLabelText("pilih file"), { target: { files: [file] } });
    return file;
  };

  it("judul terisi otomatis dari periode lalu dari nama file (v5), mengirim file, lalu membuka detail dengan peringatannya", async () => {
    datasetAPI.unggah.mockResolvedValue({ id: "baru1", peringatan: [{ code: "FILE_PERNAH_DIUNGGAH", dataset_id: "lama", judul: "Data Lama" }] });
    datasetAPI.fetchById.mockResolvedValue(dataset({ id: "baru1" }));
    renderDi(admin, "/dataset/unggah");

    fireEvent.change(screen.getByLabelText("Periode"), { target: { value: "2026-10" } });
    // Judul terisi otomatis, isiannya tersembunyi sampai diminta
    expect(screen.queryByLabelText("Judul dataset")).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Ubah judul" }));
    expect(screen.getByLabelText("Judul dataset")).toHaveValue("Data Oktober 2026");
    expect(screen.getByLabelText("Judul dataset")).toHaveFocus();
    const file = pilihFile("LHKPN_Oktober_2026.xlsx");
    expect(screen.getByLabelText("Judul dataset")).toHaveValue("LHKPN Oktober 2026");
    fireEvent.click(screen.getByRole("button", { name: "Lanjut" }));

    expect(await screen.findByText(/File yang sama persis sudah pernah diunggah sebagai "Data Lama"/)).toBeInTheDocument();
    expect(datasetAPI.unggah).toHaveBeenCalledWith({ judul: "LHKPN Oktober 2026", periode: "2026-10", file }, expect.any(Function));
    expect(datasetAPI.fetchById).toHaveBeenCalledWith("baru1");
  });

  it("header duplikat: pesan utama dan daftar header ditampilkan", async () => {
    datasetAPI.unggah.mockRejectedValue(axiosError(422, {
      code: "HEADER_DUPLIKAT", message: "File berisi header kolom yang sama lebih dari sekali.",
      errors: { file: ["Header duplikat: NIP, nip (kolom A, C)"] },
    }));
    renderDi(admin, "/dataset/unggah");

    pilihFile();
    fireEvent.click(screen.getByRole("button", { name: "Lanjut" }));

    expect(await screen.findByText("File berisi header kolom yang sama lebih dari sekali.")).toBeInTheDocument();
    expect(screen.getByText("Header duplikat: NIP, nip (kolom A, C)")).toBeInTheDocument();
    expect(screen.getByText("Kode: HEADER_DUPLIKAT")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Lanjut" })).toBeEnabled();
  });

  it.each([
    { data: { code: "KOLOM_NIP_TIDAK_ADA", message: "File tidak memiliki kolom NIP." }, pesan: "File tidak memiliki kolom NIP.", code: "KOLOM_NIP_TIDAK_ADA" },
    { data: '\n{"code":"FILE_KOSONG","message":"File tidak berisi data pegawai."}', pesan: "File tidak berisi data pegawai.", code: "FILE_KOSONG" },
  ])("422 $code tanpa rincian: pesan & kode dari server tampil, bukan pesan mentah axios", async (kasus) => {
    datasetAPI.unggah.mockRejectedValue(Object.assign(axiosError(422, kasus.data), { message: "Request failed with status code 422" }));
    renderDi(admin, "/dataset/unggah");

    pilihFile();
    fireEvent.click(screen.getByRole("button", { name: "Lanjut" }));

    expect(await screen.findByText(kasus.pesan)).toBeInTheDocument();
    expect(screen.getByText(`Kode: ${kasus.code}`)).toBeInTheDocument();
    expect(screen.queryByText(/Request failed/)).not.toBeInTheDocument();
  });

  it("file bukan .xlsx atau terlalu besar ditolak saat dipilih, dan Lanjut tetap nonaktif", async () => {
    renderDi(admin, "/dataset/unggah");

    pilihFile("pegawai.xls");
    expect(await screen.findByText(/File harus berformat Excel .xlsx/)).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Lanjut" })).toBeDisabled();

    pilihFile("besar.xlsx", 101 * 1024 * 1024);
    expect(await screen.findByText(/melebihi batas 100 MB/)).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Lanjut" })).toBeDisabled();
    expect(datasetAPI.unggah).not.toHaveBeenCalled();
  });

  it("ringkas: tanpa paragraf, ketentuan file dilipat, tombol Kembali ke daftar", () => {
    const { container } = renderDi(admin, "/dataset/unggah");

    const tahap = within(screen.getByRole("list", { name: "Tahapan unggah dataset" })).getAllByRole("listitem");
    expect(tahap.map((l) => l.textContent)).toEqual(["1Tahap 1Pilih Berkas Excel", "2Tahap 2Cek & Validasi Kolom", "3Tahap 3Selesai"]);
    expect(tahap[0]).toHaveAttribute("aria-current", "step");
    expect(screen.getByRole("heading", { name: "Unggah File Excel" }).nextElementSibling).toBeNull();
    expect(screen.getByText("Maks 100 MB, boleh berisi banyak sheet")).toBeInTheDocument();

    const ketentuan = container.querySelector("details");
    expect(ketentuan).not.toHaveAttribute("open");
    expect(within(ketentuan).getByText("Ketentuan file")).toBeInTheDocument();
    expect(within(ketentuan).getByText(/tanpa sel gabungan/)).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Kembali" })).toHaveAttribute("href", "/dataset");
  });

  it("drag & drop: berkas tampil dengan nama dan ukuran, lalu bisa dihapus", () => {
    renderDi(admin, "/dataset/unggah");
    const file = new File(["x".repeat(2048)], "pegawai.xlsx");

    fireEvent.drop(screen.getByText("Maks 100 MB, boleh berisi banyak sheet").parentElement, { dataTransfer: { files: [file] } });

    expect(screen.getByText("pegawai.xlsx")).toBeInTheDocument();
    expect(screen.getByText("2 KB")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Lanjut" })).toBeEnabled();

    fireEvent.click(screen.getByRole("button", { name: "Hapus berkas pegawai.xlsx" }));
    expect(screen.queryByText("pegawai.xlsx")).not.toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Lanjut" })).toBeDisabled();
  });
});

describe("tombol Kelola Kolom", () => {
  it("Admin HR membuka Master Kolom dari halaman Dataset", async () => {
    renderDi(admin, "/dataset");
    expect(await screen.findByRole("link", { name: "Kelola Kolom" })).toHaveAttribute("href", "/kolom");
  });

  it("Pimpinan tidak melihat tombol Kelola Kolom", async () => {
    renderDi(pimpinan, "/dataset");
    await screen.findByRole("heading", { name: "Data Excel" });
    expect(screen.queryByRole("link", { name: "Kelola Kolom" })).not.toBeInTheDocument();
  });
});

describe("detail dataset", () => {
  it("Tahap 2: Lanjut aktif setelah semua kolom diputuskan, lalu impor dan masuk Tahap 3", async () => {
    datasetAPI.fetchById.mockResolvedValue(dataset());
    datasetAPI.impor.mockResolvedValue(datasetSiap());
    renderDi(admin, "/dataset/d1");

    const tombol = await screen.findByRole("button", { name: "Lanjut" });
    expect(tombol).toBeDisabled();
    expect(screen.getByRole("heading", { name: "2 dari 4 kolom dikenali · 2 perlu ditinjau" })).toBeInTheDocument();
    expect(screen.getByText(/1 kolom Master Kolom tidak ada di file ini/)).toBeInTheDocument();

    const bpjs = screen.getByRole("group", { name: "Nomor BPJS" });
    expect(within(bpjs).getByText("Belum")).toBeInTheDocument();
    fireEvent.change(within(bpjs).getByLabelText("Tindakan"), { target: { value: "kolom_baru" } });
    expect(within(bpjs).getByLabelText("Nama resmi kolom")).toHaveValue("Nomor BPJS");
    fireEvent.change(within(bpjs).getByLabelText("Klasifikasi"), { target: { value: "pribadi" } });
    expect(within(bpjs).getByText("Sedang", { selector: "span" })).toBeInTheDocument();
    expect(within(bpjs).getByText("Siap")).toBeInTheDocument();

    const masuk = screen.getByRole("group", { name: "Tgl Masuk" });
    fireEvent.change(within(masuk).getByLabelText("Tindakan"), { target: { value: "alias" } });
    // Kolom yang sudah ada di file & kolom nonaktif tidak bisa dipilih
    await waitFor(() => expect(within(within(masuk).getByLabelText("Kolom yang ada")).getAllByRole("option").map((o) => o.textContent)).toEqual(["Pilih kolom", "Tanggal Masuk"]));
    expect(tombol).toBeDisabled();
    fireEvent.change(within(masuk).getByLabelText("Kolom yang ada"), { target: { value: "3" } });

    expect(tombol).toBeEnabled();
    fireEvent.click(tombol);

    expect(await screen.findByRole("heading", { name: "Data berhasil diimpor" })).toBeInTheDocument();
    expect(datasetAPI.impor).toHaveBeenCalledWith("d1", [
      { posisi: 3, aksi: "kolom_baru", nama: "Nomor BPJS", klasifikasi: "pribadi", tipe_data: "teks", kategori: "lainnya" },
      { posisi: 4, aksi: "alias", master_kolom_id: 3 },
    ]);
    expect(screen.getByText("Catatan Verifikasi")).toBeInTheDocument();
  });

  it("Tahap 2: kolom yang dikenal dilipat, tanpa contoh data, dan kebijakan berisi fakta", async () => {
    datasetAPI.fetchById.mockResolvedValue(dataset({ pemetaan: [
      ...dataset().pemetaan,
      { posisi: 5, header_asli: "Agama Lama", status_pemetaan: "nonaktif", master_kolom: null },
    ] }));
    renderDi(admin, "/dataset/d1");

    const ringkas = (await screen.findByText("3 kolom lainnya")).closest("details");
    expect(ringkas).not.toHaveAttribute("open");
    expect(within(ringkas).getByText("NIP")).toBeInTheDocument();
    expect(within(ringkas).getByText("Nonaktif, tidak diimpor")).toBeInTheDocument();
    expect(screen.getAllByRole("combobox", { name: "Tindakan" })).toHaveLength(2);
    expect(screen.queryByText(/Sample data|Contoh data/i)).not.toBeInTheDocument();
    expect(screen.getByText("Kolom Tinggi hanya terunduh jika ada di paket divisi, wajib pernyataan, dan tercatat di audit.")).toBeInTheDocument();
  });

  it("Tahap 2: tidak ada kolom baru, langsung bisa lanjut", async () => {
    datasetAPI.fetchById.mockResolvedValue(dataset({ pemetaan: dataset().pemetaan.slice(0, 2), kolom_hilang: [] }));
    renderDi(admin, "/dataset/d1");

    expect(await screen.findByRole("heading", { name: "2 dari 2 kolom dikenali" })).toBeInTheDocument();
    expect(screen.queryByRole("combobox", { name: "Tindakan" })).not.toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Lanjut" })).toBeEnabled();
  });

  it("Tahap 2: Kembali meminta konfirmasi, membatalkan draft, lalu membuka Tahap 1", async () => {
    datasetAPI.fetchById.mockResolvedValue(dataset());
    datasetAPI.batalkan.mockResolvedValue(dataset({ status: "dibatalkan" }));
    renderDi(admin, "/dataset/d1");

    fireEvent.click(await screen.findByRole("button", { name: "Kembali" }));
    expect(datasetAPI.batalkan).not.toHaveBeenCalled();
    const dialog = within(screen.getByRole("dialog", { name: "Kembali ke Pilih Berkas" }));
    expect(dialog.getByText(/Draft "Data Pegawai Oktober 2026" akan dibatalkan/)).toBeInTheDocument();
    fireEvent.click(dialog.getByRole("button", { name: "Batalkan Draft" }));

    expect(await screen.findByRole("heading", { name: "Unggah File Excel" })).toBeInTheDocument();
    expect(datasetAPI.batalkan).toHaveBeenCalledWith("d1");
    expect(screen.getByText("Dataset dibatalkan.")).toBeInTheDocument();
  });

  it("Tahap 3: angka nyata, catatan verifikasi, Terbitkan dengan konfirmasi, lalu tautan Atur Akses Divisi", async () => {
    datasetAPI.fetchById.mockResolvedValue(datasetSiap({ jumlah_penerima_recurring: 3 }));
    datasetAPI.terbitkan.mockResolvedValue({
      ...datasetSiap({ status: "terbit", diterbitkan_oleh: admin, diterbitkan_pada: "2026-11-02T04:00:00Z" }),
      distribusi_ringkas: { aktif: 3, kedaluwarsa: 0, dicabut: 0 },
      distribusi_dibuat: 3,
    });
    renderDi(admin, "/dataset/d1");

    expect(await screen.findByText("NIP 9X00001ZZ di baris 2, 3")).toBeInTheDocument();
    expect(screen.getByText("Birth date: 1 sel (baris 9)")).toBeInTheDocument();

    const nilai = (label) => screen.getByText(label).closest("div").querySelector("dd").textContent;
    expect(nilai("Baris data")).toBe("3.000");
    expect(nilai("Kolom terpetakan")).toBe("2");
    // 1 NIP kosong + 2 NIP duplikat + 1 tanggal
    expect(nilai("Temuan validasi")).toBe("4");
    expect(screen.queryByRole("link", { name: "Atur Akses Divisi" })).not.toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: "Terbitkan" }));
    expect(datasetAPI.terbitkan).not.toHaveBeenCalled();
    const dialog = within(screen.getByRole("dialog", { name: "Terbitkan Dataset" }));
    // Konfirmasi menyebut jumlah divisi yang akan langsung menerima (SCR-11)
    expect(dialog.getByText(/langsung dibagikan ke 3 divisi/)).toBeInTheDocument();
    fireEvent.click(dialog.getByRole("button", { name: "Terbitkan" }));

    expect(await screen.findByRole("heading", { name: "Diterbitkan ke 3 divisi" })).toBeInTheDocument();
    expect(screen.queryByText("Dataset berhasil diterbitkan dan dibagikan ke 3 divisi.")).not.toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Atur Akses Divisi" })).toHaveAttribute("href", "/pemberian-akses");

    // Detail lengkap, termasuk distribusi, tetap bisa dibuka
    fireEvent.click(screen.getByRole("button", { name: "Lihat detail dataset" }));
    expect(await screen.findByText("DIVISI KOMUNIKASI")).toBeInTheDocument();
    expect(pemberianAksesAPI.fetchDistribusi).toHaveBeenCalledWith({ dataset_id: "d1", page: 1 });
  });

  it("Tahap 3: tanpa temuan, catatan verifikasi tidak muncul", async () => {
    datasetAPI.fetchById.mockResolvedValue(datasetSiap({
      ringkasan_validasi: { ...ringkasan, nip_kosong: { jumlah: 0, baris: [] }, nip_duplikat: { jumlah: 0, contoh: [] }, tanggal_tidak_valid: {} },
    }));
    renderDi(admin, "/dataset/d1");

    await screen.findByRole("heading", { name: "Data berhasil diimpor" });
    expect(screen.queryByText("Catatan Verifikasi")).not.toBeInTheDocument();
  });

  it("Tahap 3: Batalkan lewat konfirmasi, lalu kembali ke Tahap 1", async () => {
    datasetAPI.fetchById.mockResolvedValue(datasetSiap());
    datasetAPI.batalkan.mockResolvedValue(datasetSiap({ status: "dibatalkan" }));
    renderDi(admin, "/dataset/d1");

    fireEvent.click(await screen.findByRole("button", { name: "Batalkan" }));
    fireEvent.click(within(screen.getByRole("dialog", { name: "Batalkan Dataset" })).getByRole("button", { name: "Batalkan" }));

    expect(await screen.findByRole("heading", { name: "Unggah File Excel" })).toBeInTheDocument();
    expect(datasetAPI.batalkan).toHaveBeenCalledWith("d1");
  });

  it("ketiga tahap tidak memuat klaim yang tidak benar", async () => {
    const KLAIM = /Jawa Barat|Terenkripsi|\bERP\b|Partisi|\bQ3\b|\d+\s*%\s*Akurat|Akurat|masked|disamarkan|dekripsi|SK Direksi|proteksi sandi|diperbarui otomatis|Siti Pratiwi|v2\.4/i;

    const tahap1 = renderDi(admin, "/dataset/unggah");
    expect(tahap1.container.textContent).not.toMatch(KLAIM);
    tahap1.unmount();

    datasetAPI.fetchById.mockResolvedValue(dataset());
    const tahap2 = renderDi(admin, "/dataset/d1");
    await screen.findByRole("button", { name: "Lanjut" });
    expect(tahap2.container.textContent).not.toMatch(KLAIM);
    tahap2.unmount();

    datasetAPI.fetchById.mockResolvedValue(datasetSiap());
    const tahap3 = renderDi(admin, "/dataset/d1");
    await screen.findByRole("heading", { name: "Data berhasil diimpor" });
    expect(tahap3.container.textContent).not.toMatch(KLAIM);
  });

  it("dataset terbit yang dibuka lagi: halaman detail biasa dengan tautan Atur Akses Divisi", async () => {
    datasetAPI.fetchById.mockResolvedValue(datasetSiap({ status: "terbit", distribusi_ringkas: { aktif: 1, kedaluwarsa: 0, dicabut: 0 } }));
    renderDi(admin, "/dataset/d1");

    expect(await screen.findByRole("heading", { name: "Pemetaan Kolom" })).toBeInTheDocument();
    expect(screen.queryByRole("list", { name: "Tahapan unggah dataset" })).not.toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Atur Akses Divisi" })).toHaveAttribute("href", "/pemberian-akses");
  });

  it("terbit: tarik wajib alasan 10 karakter, lalu distribusi dicabut", async () => {
    datasetAPI.fetchById.mockResolvedValue(datasetSiap({ status: "terbit", distribusi_ringkas: { aktif: 1, kedaluwarsa: 0, dicabut: 0 } }));
    datasetAPI.tarik.mockResolvedValue({
      ...datasetSiap({ status: "ditarik", alasan_tutup: "File salah periode, diganti." }),
      distribusi_ringkas: { aktif: 0, kedaluwarsa: 0, dicabut: 1 }, distribusi_dicabut: 1,
    });
    renderDi(admin, "/dataset/d1");

    fireEvent.click(await screen.findByRole("button", { name: "Tarik" }));
    const dialog = within(screen.getByRole("dialog", { name: "Tarik Dataset" }));
    const tombol = dialog.getByRole("button", { name: "Tarik" });
    expect(tombol).toBeDisabled();

    fireEvent.change(dialog.getByLabelText("Alasan"), { target: { value: "pendek" } });
    expect(tombol).toBeDisabled();
    fireEvent.change(dialog.getByLabelText("Alasan"), { target: { value: "  File salah periode, diganti.  " } });
    fireEvent.click(tombol);

    expect(await screen.findByText("Dataset ditarik; 1 distribusi aktif dicabut.")).toBeInTheDocument();
    expect(datasetAPI.tarik).toHaveBeenCalledWith("d1", "File salah periode, diganti.");
    expect(screen.getByText("0 aktif · 0 kedaluwarsa · 1 dicabut")).toBeInTheDocument();
  });

  it("periode sudah terbit: pesan dengan tautan ke dataset yang terbit", async () => {
    datasetAPI.fetchById.mockResolvedValue(datasetSiap());
    datasetAPI.terbitkan.mockRejectedValue(axiosError(409, {
      code: "PERIODE_SUDAH_TERBIT", message: "Sudah ada dataset terbit untuk periode ini.", dataset_id: "terbit1",
    }));
    renderDi(admin, "/dataset/d1");

    fireEvent.click(await screen.findByRole("button", { name: "Terbitkan" }));
    fireEvent.click(within(screen.getByRole("dialog", { name: "Terbitkan Dataset" })).getByRole("button", { name: "Terbitkan" }));

    expect(await screen.findByText("Sudah ada dataset terbit untuk periode ini.")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Lihat dataset yang sudah terbit" })).toHaveAttribute("href", "/dataset/terbit1");
  });

  it("Pimpinan: tanpa aksi, tanpa pilihan keputusan", async () => {
    datasetAPI.fetchById.mockResolvedValue(datasetSiap({ ringkasan_validasi: { ...ringkasan, nip_duplikat: { jumlah: 2 } } }));
    renderDi(pimpinan, "/dataset/d1");

    expect(await screen.findByText("2 baris memiliki NIP yang sama dengan baris lain.")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Terbitkan" })).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Batalkan" })).not.toBeInTheDocument();
    expect(screen.queryByRole("list", { name: "Tahapan unggah dataset" })).not.toBeInTheDocument();
    expect(screen.getByRole("heading", { name: "Pemetaan Kolom" })).toBeInTheDocument();
  });
});
