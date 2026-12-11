import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { dataSayaAPI } from "../services/dataSayaAPI";
import { pernyataanAPI } from "../services/pernyataanAPI";
import DataSaya from "../pages/DataSaya";
import PernyataanModal from "../components/PernyataanModal";

vi.mock("../services/dataSayaAPI", () => ({ dataSayaAPI: { fetchAll: vi.fn(), fetchById: vi.fn(), unduh: vi.fn() } }));
vi.mock("../services/pernyataanAPI", () => ({ pernyataanAPI: { aktif: vi.fn() } }));

const axiosError = (status, data) => Object.assign(new Error("gagal"), { response: { status, data } });
const jamLagi = (jam) => new Date(Date.now() + jam * 3600 * 1000).toISOString();

const distribusi = (atribut = {}) => ({
  id: "d1", status: "aktif", status_efektif: "aktif",
  dataset: { id: "ds1", judul: "Data Pegawai Oktober 2026", periode: "2026-10" },
  tersedia_pada: "2026-11-02T03:00:00Z", berlaku_sampai: jamLagi(72),
  jumlah_kolom: 18, jumlah_unduhan_divisi: 2,
  ...atribut,
});
const template = (versi = 1) => ({ id: `t${versi}`, versi, isi_id: `Saya menyatakan menjaga kerahasiaan data (v${versi}).`, isi_en: `I declare (v${versi}).` });
const detail = {
  ...distribusi(), jumlah_baris: 3000,
  kolom: [
    { kode: "nip", nama: "NIP", klasifikasi: "pribadi" },
    { kode: "nama", nama: "Nama", klasifikasi: "umum" },
  ],
  kolom_tidak_tersedia: [{ kode: "golongan", nama: "Golongan" }],
};
const TUJUAN = "Analisis kebutuhan pelatihan pegawai divisi komunikasi";

beforeEach(() => {
  vi.clearAllMocks();
  dataSayaAPI.fetchAll.mockResolvedValue([distribusi()]);
  dataSayaAPI.fetchById.mockResolvedValue(detail);
  pernyataanAPI.aktif.mockResolvedValue(template(1));
});

const bukaModal = () =>
  render(<PernyataanModal distribusiId="d1" onClose={vi.fn()} onSelesai={vi.fn()} onTidakAktif={vi.fn()} />);

describe("halaman Dataset Tersedia (SCR-14)", () => {
  it("judul halaman mengikuti nama menu", async () => {
    render(<DataSaya />);
    expect(await screen.findByRole("heading", { name: "Data Siap Unduh" })).toBeInTheDocument();
  });

  it("memisahkan data yang bisa diunduh dari riwayat dan menandai sisa waktu < 24 jam", async () => {
    dataSayaAPI.fetchAll.mockResolvedValue([
      distribusi({ id: "d1", berlaku_sampai: jamLagi(5) }),
      distribusi({ id: "d2", status: "dicabut", status_efektif: "dicabut", dataset: { id: "ds0", judul: "Data Pegawai September 2026", periode: "2026-09" } }),
    ]);
    render(<DataSaya />);

    const bisa = within(await screen.findByRole("list", { name: "Data yang bisa diunduh" }));
    expect(bisa.getByText("Data Pegawai Oktober 2026")).toBeInTheDocument();
    expect(bisa.getByText(/Sisa [45] jam/)).toHaveClass("bg-peringatan-muda");
    expect(bisa.getAllByRole("button", { name: "Unduh" })).toHaveLength(1);
    expect(dataSayaAPI.fetchAll).toHaveBeenCalledWith(true);

    const riwayat = within(screen.getByRole("region", { name: "Riwayat 90 hari terakhir" }));
    expect(riwayat.getByText("Data Pegawai September 2026")).toBeInTheDocument();
    expect(riwayat.getByText("Dicabut")).toBeInTheDocument();
    expect(riwayat.queryByRole("button", { name: "Unduh" })).not.toBeInTheDocument();
  });

  it("menampilkan sisa hari tanpa peringatan bila masih lebih dari sehari", async () => {
    render(<DataSaya />);
    expect(await screen.findByText(/Sisa [23] hari/)).toHaveClass("bg-sukses-muda");
  });

  it("menampilkan teks kosong bila belum ada data", async () => {
    dataSayaAPI.fetchAll.mockResolvedValue([]);
    render(<DataSaya />);
    expect(await screen.findByText("Belum ada data yang bisa diunduh untuk divisi Anda.")).toBeInTheDocument();
  });

  it("setelah unduh berhasil, dialog menampilkan layar sukses + nama file, daftar dimuat ulang, Selesai menutup", async () => {
    dataSayaAPI.unduh.mockResolvedValue("PRISM_2026-10_KOMKORP.xlsx");
    render(<DataSaya />);

    fireEvent.click(await screen.findByRole("button", { name: "Unduh" }));
    const dialog = within(await screen.findByRole("dialog"));
    fireEvent.change(await dialog.findByLabelText("Tujuan penggunaan data"), { target: { value: TUJUAN } });
    fireEvent.click(dialog.getByLabelText(/menyetujui pernyataan/));
    fireEvent.click(dialog.getByRole("button", { name: "Setuju & Unduh" }));

    expect(await dialog.findByText("File berhasil diunduh")).toBeInTheDocument();
    expect(dialog.getByText(/PRISM_2026-10_KOMKORP\.xlsx/)).toBeInTheDocument();
    await waitFor(() => expect(dataSayaAPI.fetchAll).toHaveBeenCalledTimes(2));
    fireEvent.click(dialog.getByRole("button", { name: "Selesai" }));
    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
  });

  it("410 dari server menutup modal dan menampilkan alasan", async () => {
    dataSayaAPI.unduh.mockRejectedValue(axiosError(410, { message: "Akses ke data ini sudah berakhir.", code: "DISTRIBUSI_TIDAK_AKTIF" }));
    render(<DataSaya />);

    fireEvent.click(await screen.findByRole("button", { name: "Unduh" }));
    const dialog = within(await screen.findByRole("dialog"));
    fireEvent.change(await dialog.findByLabelText("Tujuan penggunaan data"), { target: { value: TUJUAN } });
    fireEvent.click(dialog.getByLabelText(/menyetujui pernyataan/));
    fireEvent.click(dialog.getByRole("button", { name: "Setuju & Unduh" }));

    expect(await screen.findByText("Akses ke data ini sudah berakhir.")).toBeInTheDocument();
    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
  });
});

describe("modal pernyataan (SCR-15)", () => {
  it("menampilkan teks pernyataan, kolom beserta klasifikasi, dan kolom yang tidak tersedia", async () => {
    bukaModal();
    const dialog = within(await screen.findByRole("dialog", { name: /Unduh Data Pegawai Oktober 2026/ }));

    expect(await dialog.findByText(/menjaga kerahasiaan data \(v1\)/)).toBeInTheDocument();
    expect(dialog.getByText("Pernyataan kerahasiaan (versi 1)")).toBeInTheDocument();
    const kolom = within(dialog.getByRole("list", { name: "Daftar kolom yang diunduh" }));
    expect(kolom.getAllByRole("listitem")).toHaveLength(2);
    expect(kolom.getByText("Sedang")).toBeInTheDocument();
    expect(dialog.getByText(/2 kolom untuk 3\.000 pegawai/)).toBeInTheDocument();
    expect(dialog.getByText(/tidak ikut diunduh: Golongan/)).toBeInTheDocument();
  });

  it.each([
    ["tujuan terlalu pendek", "Analisis pegawai", true],
    ["karakter berulang", "aaaaaaaaaaaaaaaaaaaaaaaaa", true],
    ["3 kata tetapi kurang dari 4 huruf berbeda", "aa bb ab aa bb ab aa bb", true],
    ["kurang dari 3 kata", "Analisispelatihanpegawaidivisi", true],
  ])("tombol tetap nonaktif bila %s", async (_, tujuan, centang) => {
    bukaModal();
    const dialog = within(await screen.findByRole("dialog"));
    fireEvent.change(await dialog.findByLabelText("Tujuan penggunaan data"), { target: { value: tujuan } });
    if (centang) fireEvent.click(dialog.getByLabelText(/menyetujui pernyataan/));
    expect(dialog.getByRole("button", { name: "Setuju & Unduh" })).toBeDisabled();
  });

  it("tombol aktif hanya jika tujuan valid DAN persetujuan dicentang, lalu mengirim isian apa adanya", async () => {
    dataSayaAPI.unduh.mockResolvedValue("PRISM.xlsx");
    const onSelesai = vi.fn();
    render(<PernyataanModal distribusiId="d1" onClose={vi.fn()} onSelesai={onSelesai} onTidakAktif={vi.fn()} />);
    const dialog = within(await screen.findByRole("dialog"));
    const tombol = () => dialog.getByRole("button", { name: "Setuju & Unduh" });

    const tujuan = await dialog.findByLabelText("Tujuan penggunaan data");
    expect(tujuan).toHaveValue("");
    expect(tujuan).toHaveAttribute("autocomplete", "off");
    expect(tombol()).toBeDisabled();

    fireEvent.change(tujuan, { target: { value: TUJUAN } });
    expect(dialog.getByText(`${TUJUAN.length}/500`)).toBeInTheDocument();
    expect(tombol()).toBeDisabled();

    fireEvent.click(dialog.getByLabelText(/menyetujui pernyataan/));
    expect(tombol()).toBeEnabled();

    fireEvent.click(tombol());
    await waitFor(() => expect(onSelesai).toHaveBeenCalledWith(expect.stringMatching(/berhasil diunduh/)));
    expect(dataSayaAPI.unduh).toHaveBeenCalledWith("d1", {
      pernyataan_template_id: "t1", setuju: true, tujuan_penggunaan: TUJUAN, bahasa: "id",
    });
    // Layar sukses menggantikan isian; unduhan berikutnya membuka dialog baru yang kosong (BR-053)
    expect(await dialog.findByText("File berhasil diunduh")).toBeInTheDocument();
    expect(dialog.queryByLabelText("Tujuan penggunaan data")).not.toBeInTheDocument();
  });

  it("409 PERNYATAAN_BERUBAH memuat teks versi baru dan meminta persetujuan ulang", async () => {
    dataSayaAPI.unduh.mockRejectedValueOnce(axiosError(409, { message: "Pernyataan berubah.", code: "PERNYATAAN_BERUBAH" }));
    pernyataanAPI.aktif.mockResolvedValueOnce(template(1)).mockResolvedValueOnce(template(2));
    bukaModal();
    const dialog = within(await screen.findByRole("dialog"));

    fireEvent.change(await dialog.findByLabelText("Tujuan penggunaan data"), { target: { value: TUJUAN } });
    fireEvent.click(dialog.getByLabelText(/menyetujui pernyataan/));
    fireEvent.click(dialog.getByRole("button", { name: "Setuju & Unduh" }));

    expect(await dialog.findByText(/menjaga kerahasiaan data \(v2\)/)).toBeInTheDocument();
    expect(dialog.getByText(/baru saja diperbarui/)).toBeInTheDocument();
    expect(dialog.getByLabelText(/menyetujui pernyataan/)).not.toBeChecked();
    expect(dialog.getByRole("button", { name: "Setuju & Unduh" })).toBeDisabled();
  });

  it("galat lain tampil di dalam modal beserta pesan server", async () => {
    dataSayaAPI.unduh.mockRejectedValue(axiosError(403, { message: "Bukan divisi Anda.", code: "BUKAN_DIVISI_ANDA" }));
    bukaModal();
    const dialog = within(await screen.findByRole("dialog"));

    fireEvent.change(await dialog.findByLabelText("Tujuan penggunaan data"), { target: { value: TUJUAN } });
    fireEvent.click(dialog.getByLabelText(/menyetujui pernyataan/));
    fireEvent.click(dialog.getByRole("button", { name: "Setuju & Unduh" }));

    expect(await dialog.findByText("Bukan divisi Anda.")).toBeInTheDocument();
    expect(dialog.getByLabelText("Tujuan penggunaan data")).toHaveValue(TUJUAN);
  });

  it("menampilkan galat bila pernyataan belum ada", async () => {
    pernyataanAPI.aktif.mockRejectedValue(axiosError(404, { message: "Pernyataan belum tersedia.", code: "PERNYATAAN_BELUM_ADA" }));
    bukaModal();
    expect(await screen.findByText("Pernyataan belum tersedia.")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Setuju & Unduh" })).not.toBeInTheDocument();
  });
});
