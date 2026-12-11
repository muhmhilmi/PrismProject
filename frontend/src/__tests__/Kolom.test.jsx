import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { kolomAPI } from "../services/kolomAPI";
import { MemoryRouter } from "react-router-dom";
import Kolom from "../pages/Kolom";

vi.mock("../services/kolomAPI", () => ({
  kolomAPI: {
    fetchAll: vi.fn(), create: vi.fn(), update: vi.fn(), setStatus: vi.fn(), tambahAlias: vi.fn(), hapusAlias: vi.fn(),
  },
}));

const kolom = (atribut) => ({
  klasifikasi: "umum", tipe_data: "teks", kategori: "data_pribadi", is_kunci: false, is_active: true, klasifikasi_ditinjau: true, keterangan: null, jumlah_paket: 0,
  ...atribut,
});

const daftarKolom = [
  kolom({ id: 1, urutan: 2, kode: "nip", nama: "NIP", klasifikasi: "pribadi", is_kunci: true, jumlah_paket: 3,
    alias: [{ id: 11, nama: "NIP", sumber: "seed" }] }),
  kolom({ id: 2, urutan: 28, kode: "birth_date", nama: "Birth date", klasifikasi: "pribadi", tipe_data: "tanggal",
    alias: [{ id: 21, nama: "Birth date", sumber: "seed" }, { id: 22, nama: "Tgl Lahir", sumber: "manual" }] }),
  kolom({ id: 3, urutan: 95, kode: "no_ktp", nama: "No KTP", klasifikasi: "sensitif", klasifikasi_ditinjau: false,
    alias: [{ id: 31, nama: "No KTP", sumber: "seed" }] }),
];

const barisDari = async (nama) => (await screen.findByText(nama, { selector: "p" })).closest("tr");
const namaTampil = () => screen.getAllByRole("row").slice(1).map((baris) => within(baris).getAllByRole("cell")[1].querySelector("p").textContent);

beforeEach(() => {
  vi.clearAllMocks();
  kolomAPI.fetchAll.mockResolvedValue(daftarKolom);
});

describe("halaman Master Kolom", () => {
  it("punya tautan kembali ke Dataset karena tidak lagi menjadi menu sendiri", async () => {
    render(<MemoryRouter><Kolom /></MemoryRouter>);
    expect(await screen.findByRole("link", { name: /Kembali ke Dataset/ })).toHaveAttribute("href", "/dataset");
  });

  it("menampilkan klasifikasi, tanda belum ditinjau, dan mengunci nonaktif untuk kolom NIP", async () => {
    render(<MemoryRouter><Kolom /></MemoryRouter>);

    const barisNip = await barisDari("NIP");
    expect(within(barisNip).getByText("Sedang")).toBeInTheDocument();
    expect(within(barisNip).getByText("Kolom kunci pegawai")).toBeInTheDocument();
    expect(within(barisNip).getAllByRole("cell")[5]).toHaveTextContent("3"); // jumlah paket
    expect(within(barisNip).getByRole("button", { name: "Nonaktifkan" })).toBeDisabled();

    const barisKtp = await barisDari("No KTP");
    expect(within(barisKtp).getByText("Tinggi")).toBeInTheDocument();
    expect(within(barisKtp).getByText("Belum ditinjau")).toBeInTheDocument();
    expect(within(barisKtp).getByRole("button", { name: "Nonaktifkan" })).toBeEnabled();
  });

  it("tabel digulir di dalam kotak dengan header menempel; jumlah hasil mengikuti filter", async () => {
    render(<MemoryRouter><Kolom /></MemoryRouter>);
    await barisDari("NIP");

    const kotak = screen.getByRole("region", { name: "Daftar kolom" });
    expect(kotak).toHaveClass("overflow-auto");
    expect(within(kotak).getByRole("table").querySelector("thead")).toHaveClass("sticky", "top-0");
    expect(screen.getByText(`${daftarKolom.length} kolom`)).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText("Cari kolom"), { target: { value: "tgl lahir" } });
    expect(screen.getByText("1 kolom")).toBeInTheDocument();
  });

  it("pencarian juga menemukan kolom lewat nama header lama (alias), dan filter bisa digabung", async () => {
    render(<MemoryRouter><Kolom /></MemoryRouter>);
    await barisDari("NIP");

    fireEvent.change(screen.getByLabelText("Cari kolom"), { target: { value: "tgl lahir" } });
    expect(namaTampil()).toEqual(["Birth date"]);

    fireEvent.change(screen.getByLabelText("Cari kolom"), { target: { value: "" } });
    fireEvent.change(screen.getByLabelText("Filter klasifikasi"), { target: { value: "pribadi" } });
    expect(namaTampil()).toEqual(["NIP", "Birth date"]);

    fireEvent.change(screen.getByLabelText("Filter klasifikasi"), { target: { value: "" } });
    fireEvent.click(screen.getByLabelText("Perlu ditinjau saja"));
    expect(namaTampil()).toEqual(["No KTP"]);
  });

  it("form ubah memberi tahu bahwa nama lama akan menjadi alias, lalu menyimpan dan memuat ulang", async () => {
    kolomAPI.update.mockResolvedValue({});
    render(<MemoryRouter><Kolom /></MemoryRouter>);

    fireEvent.click(within(await barisDari("Birth date")).getByRole("button", { name: "Ubah" }));
    const form = within(screen.getByRole("dialog", { name: "Ubah Kolom" }));
    expect(form.queryByText(/akan disimpan sebagai alias/)).not.toBeInTheDocument();

    fireEvent.change(form.getByLabelText(/Nama kolom/), { target: { value: "Tanggal Lahir" } });
    expect(form.getByText(/Nama lama "Birth date" akan disimpan sebagai alias/)).toBeInTheDocument();

    fireEvent.click(form.getByRole("button", { name: "Simpan" }));

    await screen.findByText("Kolom berhasil diperbarui.");
    expect(kolomAPI.update).toHaveBeenCalledWith(2, {
      nama: "Tanggal Lahir", klasifikasi: "pribadi", tipe_data: "tanggal", kategori: "data_pribadi", urutan: 28, keterangan: null, dapat_difilter: false,
    });
    await waitFor(() => expect(kolomAPI.fetchAll).toHaveBeenCalledTimes(2));
  });

  it("kategori bisa dipilih dan tampil di daftar", async () => {
    kolomAPI.create.mockResolvedValue({});
    render(<MemoryRouter><Kolom /></MemoryRouter>);
    const baris = await barisDari("NIP");
    expect(within(baris).getByText("Data Pribadi")).toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: "Tambah Kolom" }));
    const form = within(screen.getByRole("dialog", { name: "Tambah Kolom" }));
    fireEvent.change(form.getByLabelText(/Nama kolom/), { target: { value: "Nomor BPJS" } });
    fireEvent.change(form.getByLabelText("Kategori"), { target: { value: "payroll" } });
    fireEvent.click(form.getByRole("button", { name: "Simpan" }));

    await waitFor(() => expect(kolomAPI.create).toHaveBeenCalledWith(expect.objectContaining({ kategori: "payroll" })));
  });

  it("kolom baru default sensitif dan urutan otomatis bila tidak diisi", async () => {
    kolomAPI.create.mockResolvedValue({});
    render(<MemoryRouter><Kolom /></MemoryRouter>);
    await barisDari("NIP");

    fireEvent.click(screen.getByRole("button", { name: "Tambah Kolom" }));
    const form = within(screen.getByRole("dialog", { name: "Tambah Kolom" }));
    fireEvent.change(form.getByLabelText(/Nama kolom/), { target: { value: "Nomor BPJS" } });
    fireEvent.click(form.getByRole("button", { name: "Simpan" }));

    await waitFor(() =>
      expect(kolomAPI.create).toHaveBeenCalledWith({
        nama: "Nomor BPJS", klasifikasi: "sensitif", tipe_data: "teks", kategori: "lainnya", urutan: null, keterangan: null, dapat_difilter: false,
      })
    );
  });

  it("modal alias melindungi nama resmi, bisa menghapus dan menambah alias lain", async () => {
    kolomAPI.hapusAlias.mockResolvedValue();
    kolomAPI.tambahAlias.mockResolvedValue({});
    render(<MemoryRouter><Kolom /></MemoryRouter>);

    fireEvent.click(within(await barisDari("Birth date")).getByRole("button", { name: "Alias" }));
    const modal = within(screen.getByRole("dialog", { name: "Alias: Birth date" }));
    const [hapusResmi, hapusTglLahir] = modal.getAllByRole("button", { name: "Hapus" });
    expect(hapusResmi).toBeDisabled();

    fireEvent.click(hapusTglLahir);
    await waitFor(() => expect(kolomAPI.hapusAlias).toHaveBeenCalledWith(2, 22));

    fireEvent.change(modal.getByLabelText("Alias baru"), { target: { value: "Tanggal Lahir Pegawai" } });
    fireEvent.click(modal.getByRole("button", { name: "Tambah" }));
    await waitFor(() => expect(kolomAPI.tambahAlias).toHaveBeenCalledWith(2, "Tanggal Lahir Pegawai"));
  });

  it("menonaktifkan kolom hanya setelah dikonfirmasi", async () => {
    kolomAPI.setStatus.mockResolvedValue({});
    render(<MemoryRouter><Kolom /></MemoryRouter>);

    fireEvent.click(within(await barisDari("No KTP")).getByRole("button", { name: "Nonaktifkan" }));
    expect(kolomAPI.setStatus).not.toHaveBeenCalled();

    fireEvent.click(within(screen.getByRole("dialog", { name: "Nonaktifkan Kolom" })).getByRole("button", { name: "Nonaktifkan" }));

    await waitFor(() => expect(kolomAPI.setStatus).toHaveBeenCalledWith(3, false));
  });
});
