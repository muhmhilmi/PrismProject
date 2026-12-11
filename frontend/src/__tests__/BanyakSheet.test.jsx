import { beforeEach, describe, expect, it, vi } from "vitest";
import { act, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { MemoryRouter, Outlet, Route, Routes } from "react-router-dom";
import { datasetAPI } from "../services/datasetAPI";
import { kolomAPI } from "../services/kolomAPI";
import { lembarAPI } from "../services/lembarAPI";
import DatasetDetail from "../pages/DatasetDetail";

vi.mock("../services/datasetAPI", () => ({
  datasetAPI: { fetchById: vi.fn(), impor: vi.fn(), terbitkan: vi.fn(), batalkan: vi.fn(), tarik: vi.fn() },
}));
vi.mock("../services/kolomAPI", () => ({ kolomAPI: { fetchAll: vi.fn() } }));
vi.mock("../services/lembarAPI", () => ({ lembarAPI: { fetchAll: vi.fn() } }));
vi.mock("../services/pemberianAksesAPI", () => ({ pemberianAksesAPI: { fetchDistribusi: vi.fn() } }));

const admin = { id: 1, name: "Admin Uji", role: "admin_hr" };
const POKOK = { id: 1, kode: "data_pegawai", nama: "Data Pegawai", is_utama: true, ada_nip: true };
const DIKLAT = { id: 2, kode: "riwayat_diklat", nama: "Riwayat Diklat", is_utama: false, ada_nip: true };
const NIP = { id: 1, kode: "nip", nama: "NIP", klasifikasi: "pribadi" };
const NIP_DIKLAT = { id: 10, kode: "riwayat_diklat__nip", nama: "NIP", klasifikasi: "pribadi" };

const kolom = (posisi, header, status = "baru", master = null) => ({ posisi, header_asli: header, status_pemetaan: status, master_kolom: master, saran_klasifikasi: null });
const sheet = (posisi, nama, status, lembar, pemetaan, atribut = {}) => ({
  posisi, nama_sheet: nama, status_pemetaan: status, lembar, jumlah_baris: null, jumlah_kolom: pemetaan.length,
  kolom_hilang: [], ringkasan_validasi: null, pemetaan, ...atribut,
});

const dataset = (atribut = {}) => ({
  id: "d1", judul: "Data Bulanan Oktober 2026", periode: "2026-10", status: "draft",
  nama_file_asli: "bulanan.xlsx", ukuran_file: 9_000_000, jumlah_baris: null,
  pemetaan: [kolom(1, "NIP", "dikenal", NIP)], kolom_hilang: [], ringkasan_validasi: null, impor: null,
  lembar: [
    sheet(1, "Data Pegawai", "dikenal", POKOK, [kolom(1, "NIP", "dikenal", NIP)]),
    sheet(2, "Riwayat Diklat", "dikenal", DIKLAT, [kolom(1, "NIP", "dikenal", NIP_DIKLAT), kolom(2, "Biaya")]),
    sheet(3, "Mutasi", "baru", null, [kolom(1, "NIP"), kolom(2, "Unit Baru")]),
    sheet(4, "Catatan", "abaikan", null, []),
  ],
  diunggah_oleh: { id: 1, name: "Admin Uji" }, diimpor_pada: null, diterbitkan_oleh: null, diterbitkan_pada: null,
  ditutup_oleh: null, ditutup_pada: null, alasan_tutup: null, created_at: "2026-11-02T03:00:00Z",
  ...atribut,
});

const renderDetail = () =>
  render(
    <MemoryRouter initialEntries={["/dataset/d1"]}>
      <Routes>
        <Route element={<Outlet context={{ user: admin }} />}>
          <Route path="/dataset/:id" element={<DatasetDetail />} />
        </Route>
      </Routes>
    </MemoryRouter>
  );

beforeEach(() => {
  vi.clearAllMocks();
  kolomAPI.fetchAll.mockResolvedValue([{ ...NIP, is_active: true, lembar_id: 1 }, { ...NIP_DIKLAT, is_active: true, lembar_id: 2 }]);
  lembarAPI.fetchAll.mockResolvedValue([{ ...POKOK, is_active: true }, { ...DIKLAT, is_active: true }]);
});

describe("Tahap 2 file banyak sheet", () => {
  it("memandu keputusan per sheet, lalu mengirim keputusan sheet & kolom", async () => {
    datasetAPI.fetchById.mockResolvedValue(dataset());
    datasetAPI.impor.mockResolvedValue(dataset({ impor: { status: "antre", progres: null, galat: null } }));
    renderDetail();

    expect(await screen.findByRole("heading", { name: "File ini berisi 4 sheet" })).toBeInTheDocument();
    const daftar = within(screen.getByRole("navigation", { name: "Daftar sheet" }));
    expect(daftar.getByRole("button", { name: /Mutasi\s*Sheet baru · perlu keputusan/ })).toBeInTheDocument();
    expect(daftar.getByRole("button", { name: /Catatan\s*Kosong · dilewati/ })).toBeInTheDocument();
    const impor = screen.getByRole("button", { name: "Impor semua sheet" });
    expect(impor).toBeDisabled();
    expect(screen.getByText("0 dari 2 sheet sudah diputuskan")).toBeInTheDocument();

    // Sheet pertama yang perlu keputusan langsung terbuka: header baru di sheet yang dikenal
    expect(screen.getByRole("heading", { name: "Riwayat Diklat" })).toBeInTheDocument();
    const biaya = screen.getByRole("group", { name: "Biaya" });
    fireEvent.change(within(biaya).getByLabelText("Tindakan"), { target: { value: "kolom_baru" } });

    fireEvent.click(screen.getByRole("button", { name: "Berikutnya: Mutasi" }));
    expect(screen.getByRole("heading", { name: "Mutasi" })).toBeInTheDocument();
    expect(screen.getByText("Unit Baru")).toBeInTheDocument();
    fireEvent.click(screen.getByLabelText(/Jenis data baru/));
    expect(screen.getByLabelText("Nama jenis data")).toHaveValue("Mutasi");
    fireEvent.change(screen.getByLabelText("Nama jenis data"), { target: { value: "Riwayat Mutasi" } });

    expect(screen.getByText("2 dari 2 sheet sudah diputuskan")).toBeInTheDocument();
    expect(daftar.getByRole("button", { name: /Jenis data baru: Riwayat Mutasi/ })).toBeInTheDocument();
    fireEvent.click(impor);

    await waitFor(() => expect(datasetAPI.impor).toHaveBeenCalledWith("d1",
      [{ lembar: 2, posisi: 2, aksi: "kolom_baru", nama: "Biaya", klasifikasi: "sensitif", tipe_data: "teks", kategori: "lainnya" }],
      [{ posisi: 3, aksi: "lembar_baru", nama: "Riwayat Mutasi" }]));
    expect(await screen.findByRole("heading", { name: "Sedang mengimpor data" })).toBeInTheDocument();
  });

  it("sheet yang disamakan hanya bisa memilih jenis data yang belum ada di file", async () => {
    datasetAPI.fetchById.mockResolvedValue(dataset());
    renderDetail();

    fireEvent.click(await screen.findByRole("button", { name: /Mutasi\s*Sheet baru/ }));
    fireEvent.click(screen.getByLabelText(/Sama dengan jenis data yang sudah ada/));
    await waitFor(() => expect(within(screen.getByLabelText("Jenis data tujuan")).getAllByRole("option").map((o) => o.textContent))
      .toEqual(["Pilih jenis data"]));
  });

  it("saran \"mirip dengan…\" untuk kolom & sheet baru: hanya ditawarkan, diterapkan saat diklik (v4)", async () => {
    const BIAYA = { id: 11, kode: "riwayat_diklat__biaya_pelatihan", nama: "Biaya Pelatihan", klasifikasi: "umum", is_active: true, lembar_id: 2 };
    const MUTASI = { id: 3, kode: "riwayat_mutasi", nama: "Riwayat Mutasi", is_utama: false, ada_nip: true, is_active: true };
    kolomAPI.fetchAll.mockResolvedValue([{ ...NIP, is_active: true, lembar_id: 1 }, { ...NIP_DIKLAT, is_active: true, lembar_id: 2 }, BIAYA]);
    lembarAPI.fetchAll.mockResolvedValue([{ ...POKOK, is_active: true }, { ...DIKLAT, is_active: true }, MUTASI]);
    const d = dataset();
    d.lembar[1].pemetaan[1] = { ...kolom(2, "Biaya"), saran_kolom: { id: 11, nama: "Biaya Pelatihan", klasifikasi: "umum", skor: 75 } };
    d.lembar[2] = { ...d.lembar[2], saran_lembar: { id: 3, nama: "Riwayat Mutasi", skor: 75 } };
    datasetAPI.fetchById.mockResolvedValue(d);
    datasetAPI.impor.mockResolvedValue(dataset({ impor: { status: "antre", progres: null, galat: null } }));
    renderDetail();

    await screen.findByText(/Mirip kolom/);
    const biaya = screen.getByRole("group", { name: "Biaya" });
    expect(within(biaya).getByText("Mirip kolom “Biaya Pelatihan” (75%). Bisa jadi kolom yang sama dengan judul berbeda.")).toBeInTheDocument();
    // Belum diterapkan sebelum Admin memilih
    expect(within(biaya).getByLabelText("Tindakan")).toHaveValue("");
    fireEvent.click(within(biaya).getByRole("button", { name: "Samakan “Biaya” dengan kolom “Biaya Pelatihan”" }));
    expect(within(biaya).getByLabelText("Tindakan")).toHaveValue("alias");
    expect(within(biaya).getByLabelText("Kolom yang ada")).toHaveValue("11");
    expect(within(biaya).queryByText(/Mirip kolom/)).not.toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: "Berikutnya: Mutasi" }));
    expect(screen.getByText(/Nama sheet ini mirip jenis data “Riwayat Mutasi” \(75%\)/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Samakan dengan Riwayat Mutasi" }));
    expect(screen.getByLabelText("Jenis data tujuan")).toHaveValue("3");
    fireEvent.click(screen.getByRole("button", { name: "Impor semua sheet" }));

    await waitFor(() => expect(datasetAPI.impor).toHaveBeenCalledWith("d1",
      [{ lembar: 2, posisi: 2, aksi: "alias", master_kolom_id: 11 }],
      [{ posisi: 3, aksi: "alias", lembar_id: 3 }]));
  });

  it("v5: file tanpa sheet data pokok tetap bisa diimpor, dengan penjelasan pembatas pegawai", async () => {
    const d = dataset();
    datasetAPI.fetchById.mockResolvedValue(dataset({ lembar: d.lembar.filter((s) => s.posisi !== 1) }));
    datasetAPI.impor.mockResolvedValue(dataset({ impor: { status: "antre", progres: null, galat: null } }));
    renderDetail();

    const biaya = await screen.findByRole("group", { name: "Biaya" });
    fireEvent.change(within(biaya).getByLabelText("Tindakan"), { target: { value: "kolom_baru" } });
    fireEvent.click(screen.getByRole("button", { name: /Mutasi\s*Sheet baru/ }));
    fireEvent.click(screen.getByLabelText(/Jenis data baru/));
    expect(screen.getByText(/File ini tidak berisi “Data Pegawai” — tidak apa-apa/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Impor semua sheet" }));
    await waitFor(() => expect(datasetAPI.impor).toHaveBeenCalled());
  });

  it("v5: file LHKPN satu sheet (bukan data pokok) diputuskan per sheet; semua dilewati → Impor nonaktif", async () => {
    datasetAPI.fetchById.mockResolvedValue(dataset({ lembar: [sheet(1, "LHKPN", "baru", null, [kolom(1, "NIP"), kolom(2, "Harta")])] }));
    renderDetail();

    expect(await screen.findByRole("heading", { name: "LHKPN" })).toBeInTheDocument();
    fireEvent.click(screen.getByLabelText(/Lewati/));
    expect(screen.getByText("Semua sheet dilewati. Pilih minimal satu sheet untuk diimpor.")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /Impor/ })).toBeDisabled();
  });
});

describe("impor latar", () => {
  it("menampilkan progres per sheet lalu Tahap 3 saat selesai", async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    datasetAPI.fetchById
      .mockResolvedValueOnce(dataset({ impor: { status: "berjalan", galat: null, progres: { sheet: "Riwayat Diklat", sheet_ke: 2, total_sheet: 3, baris: 4000 } } }))
      .mockResolvedValueOnce(dataset({ status: "siap", jumlah_baris: 3000, impor: null, ringkasan_validasi: {
        jumlah_baris: 3000, baris_kosong_dilewati: 0, nip_kosong: { jumlah: 0, baris: [] }, nip_duplikat: { jumlah: 0, contoh: [] }, tanggal_tidak_valid: {}, angka_presisi_hilang: {},
      } }));
    renderDetail();

    expect(await screen.findByText("Sheet 2 dari 3: Riwayat Diklat")).toBeInTheDocument();
    expect(screen.getByText("4.000 baris sudah diproses")).toBeInTheDocument();
    expect(screen.getByRole("progressbar")).toHaveAttribute("aria-valuenow", "33");

    await act(async () => {
      await vi.advanceTimersByTimeAsync(2100);
    });
    expect(await screen.findByRole("heading", { name: "Data berhasil diimpor" })).toBeInTheDocument();
    expect(screen.getByRole("heading", { name: "Isi file" })).toBeInTheDocument();
    vi.useRealTimers();
  });

  it("galat impor latar ditampilkan di atas keputusan, dataset tetap draft", async () => {
    datasetAPI.fetchById.mockResolvedValue(dataset({ impor: { status: "gagal", progres: null, galat: {
      message: "Ada kolom berisi data tetapi tanpa header di baris 1.", code: "HEADER_KOSONG", errors: { file: ["Kolom tanpa header tetapi berisi data: D (Mutasi)"] },
    } } }));
    renderDetail();

    expect(await screen.findByText("Ada kolom berisi data tetapi tanpa header di baris 1.")).toBeInTheDocument();
    expect(screen.getByText("Kolom tanpa header tetapi berisi data: D (Mutasi)")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Impor semua sheet" })).toBeInTheDocument();
  });
});
