import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import { lembarAPI } from "../services/lembarAPI";
import { kolomAPI } from "../services/kolomAPI";
import JenisData from "../pages/JenisData";
import ChecklistFieldKategori from "../components/ChecklistFieldKategori";
import { PenyediaToast } from "../components/Toast";

vi.mock("../services/lembarAPI", () => ({
  lembarAPI: { fetchAll: vi.fn(), update: vi.fn(), setStatus: vi.fn(), setKunci: vi.fn(), addAlias: vi.fn(), removeAlias: vi.fn() },
}));
vi.mock("../services/kolomAPI", () => ({ kolomAPI: { fetchAll: vi.fn() } }));

const POKOK = { id: 1, kode: "data_pegawai", nama: "Data Pegawai", is_utama: true, is_active: true, jumlah_kolom: 132, kolom_perlu_ditinjau: 0,
  kolom_kunci: { id: 1, kode: "nip", nama: "NIP" }, alias: [{ id: 1, nama: "Data Pegawai", sumber: "sistem" }, { id: 2, nama: "Sheet1", sumber: "sistem" }] };
const DIKLAT = { id: 2, kode: "riwayat_diklat", nama: "Riwayat Diklat", is_utama: false, is_active: true, jumlah_kolom: 3, kolom_perlu_ditinjau: 3,
  kolom_kunci: null, alias: [{ id: 3, nama: "Riwayat Diklat", sumber: "unggahan" }, { id: 4, nama: "Diklat", sumber: "manual" }] };

const tampilkan = () => render(<MemoryRouter><PenyediaToast><JenisData /></PenyediaToast></MemoryRouter>);

beforeEach(() => {
  vi.clearAllMocks();
  lembarAPI.fetchAll.mockResolvedValue([POKOK, DIKLAT]);
  kolomAPI.fetchAll.mockResolvedValue([
    { id: 1, nama: "NIP", lembar_id: 1, is_active: true }, { id: 10, nama: "NIP", lembar_id: 2, is_active: true }, { id: 11, nama: "Nama Diklat", lembar_id: 2, is_active: true },
  ]);
});

describe("Kelola Jenis Data", () => {
  it("menampilkan nama sheet yang dikenali; nama resmi tidak bisa dihapus; data pokok tidak bisa dinonaktifkan", async () => {
    tampilkan();
    const diklat = (await screen.findByRole("heading", { name: /Riwayat Diklat/ })).closest("li");

    expect(within(diklat).queryByRole("button", { name: "Hapus nama sheet Riwayat Diklat" })).not.toBeInTheDocument();
    expect(within(diklat).getByRole("button", { name: "Hapus nama sheet Diklat" })).toBeInTheDocument();
    expect(within(diklat).getByText(/tidak ikut terkirim ke divisi yang aksesnya dibatasi/)).toBeInTheDocument();
    expect(within(diklat).getByRole("link", { name: "3 kolom belum ditinjau tingkatnya" })).toHaveAttribute("href", "/kolom?perlu_ditinjau=1");

    const pokok = screen.getByRole("heading", { name: /Data Pegawai/ }).closest("li");
    expect(within(pokok).queryByRole("button", { name: "Nonaktifkan" })).not.toBeInTheDocument();
    expect(within(pokok).getByLabelText("Kolom NIP")).toBeDisabled();
  });

  it("menambah nama sheet lain dan memilih kolom NIP", async () => {
    lembarAPI.addAlias.mockResolvedValue({});
    lembarAPI.setKunci.mockResolvedValue({});
    tampilkan();
    const diklat = (await screen.findByRole("heading", { name: /Riwayat Diklat/ })).closest("li");

    fireEvent.change(within(diklat).getByLabelText("Tambah nama sheet lain"), { target: { value: "Diklat 2026" } });
    fireEvent.click(within(diklat).getByRole("button", { name: "Tambah" }));
    await waitFor(() => expect(lembarAPI.addAlias).toHaveBeenCalledWith(2, "Diklat 2026"));

    const nip = within(diklat).getByLabelText("Kolom NIP");
    expect(within(nip).getAllByRole("option").map((o) => o.textContent)).toEqual(["Tanpa kolom NIP", "NIP", "Nama Diklat"]);
    fireEvent.change(nip, { target: { value: "10" } });
    await waitFor(() => expect(lembarAPI.setKunci).toHaveBeenCalledWith(2, 10));
  });
});

describe("checklist kolom banyak jenis data", () => {
  it("dikelompokkan per jenis data, sehingga NIP di dua sheet bisa dibedakan", () => {
    const kolom = [
      { id: 1, nama: "NIP", kategori: "identitas_organisasi", klasifikasi: "pribadi", is_active: true, lembar: { id: 1, nama: "Data Pegawai" } },
      { id: 10, nama: "NIP", kategori: "lainnya", klasifikasi: "pribadi", is_active: true, lembar: { id: 2, nama: "Riwayat Diklat" } },
    ];
    render(<ChecklistFieldKategori kolom={kolom} selected={[10]} onChange={vi.fn()} />);

    const diklat = screen.getByRole("group", { name: /Riwayat Diklat/ });
    expect(within(diklat).getByRole("checkbox", { name: /NIP/ })).toBeChecked();
    expect(within(screen.getByRole("group", { name: /Data Pegawai/ })).getByRole("checkbox", { name: /NIP/ })).not.toBeChecked();
  });
});
