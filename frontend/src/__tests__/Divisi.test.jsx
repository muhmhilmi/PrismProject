import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { MemoryRouter, Outlet, Route, Routes } from "react-router-dom";
import { divisiAPI } from "../services/divisiAPI";
import Divisi from "../pages/Divisi";

vi.mock("../services/divisiAPI", () => ({
  divisiAPI: { fetchAll: vi.fn(), create: vi.fn(), update: vi.fn(), setStatus: vi.fn(), fetchRiwayat: vi.fn() },
}));

const admin = { id: 1, name: "Admin Uji", role: "admin_hr" };
const pimpinan = { id: 2, name: "Pimpinan Uji", role: "pimpinan" };
const daftar = [
  { id: "dv1", kode: "AKT", nama: "DIVISI AKUNTANSI", is_active: true },
  { id: "dv2", kode: null, nama: "DIVISI HUKUM", is_active: true },
];
const axiosError = (status, data) => Object.assign(new Error("gagal"), { response: { status, data } });

const renderDi = (user) =>
  render(
    <MemoryRouter initialEntries={["/divisi"]}>
      <Routes>
        <Route element={<Outlet context={{ user }} />}>
          <Route path="/divisi" element={<Divisi />} />
        </Route>
      </Routes>
    </MemoryRouter>
  );

const bukaTambah = async () => {
  const tombol = await screen.findByRole("button", { name: "Tambah Divisi" });
  tombol.focus();
  fireEvent.click(tombol);
  return { tombol, modal: within(screen.getByRole("dialog", { name: "Tambah Divisi" })) };
};

beforeEach(() => {
  vi.clearAllMocks();
  divisiAPI.fetchAll.mockResolvedValue(daftar);
});

describe("halaman Master Divisi", () => {
  it("form tidak tampil di atas tabel; tombol Tambah Divisi ada di header", async () => {
    renderDi(admin);

    await screen.findByText("DIVISI AKUNTANSI");
    expect(screen.queryByLabelText("Nama Divisi")).not.toBeInTheDocument();
    const tombol = screen.getByRole("button", { name: "Tambah Divisi" });
    expect(tombol.parentElement).toHaveClass("whitespace-nowrap", "shrink-0");
  });

  it("tabel digulir di dalam kotak dengan header menempel; jumlah hasil mengikuti filter", async () => {
    renderDi(admin);

    await screen.findByText("DIVISI AKUNTANSI");
    const kotak = screen.getByRole("region", { name: "Daftar divisi" });
    expect(kotak).toHaveClass("overflow-auto", "max-h-[max(400px,calc(100vh-300px))]");
    expect(within(kotak).getByRole("table").querySelector("thead")).toHaveClass("sticky", "top-0");
    expect(screen.getByText("2 divisi")).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText("Cari divisi"), { target: { value: "hukum" } });
    expect(screen.getByText("1 divisi")).toBeInTheDocument();
  });

  it("tambah: simpan menutup modal, tabel dimuat ulang, dan notifikasi sukses muncul", async () => {
    divisiAPI.create.mockResolvedValue({});
    renderDi(admin);

    const { modal } = await bukaTambah();
    fireEvent.change(modal.getByLabelText("Kode (opsional)"), { target: { value: "BARU" } });
    fireEvent.change(modal.getByLabelText("Nama Divisi"), { target: { value: "DIVISI BARU" } });
    fireEvent.click(modal.getByRole("button", { name: "Simpan" }));

    expect(await screen.findByText("Divisi berhasil ditambahkan.")).toBeInTheDocument();
    expect(divisiAPI.create).toHaveBeenCalledWith({ kode: "BARU", nama: "DIVISI BARU" });
    expect(screen.queryByRole("dialog", { name: "Tambah Divisi" })).not.toBeInTheDocument();
    await waitFor(() => expect(divisiAPI.fetchAll).toHaveBeenCalledTimes(2));
  });

  it("kode kosong dikirim sebagai null", async () => {
    divisiAPI.create.mockResolvedValue({});
    renderDi(admin);

    const { modal } = await bukaTambah();
    fireEvent.change(modal.getByLabelText("Nama Divisi"), { target: { value: "DIVISI BARU" } });
    fireEvent.click(modal.getByRole("button", { name: "Simpan" }));

    await waitFor(() => expect(divisiAPI.create).toHaveBeenCalledWith({ kode: null, nama: "DIVISI BARU" }));
  });

  it("error validasi tampil di dalam modal dan modal tetap terbuka", async () => {
    divisiAPI.create.mockRejectedValue(axiosError(422, { message: "Nama divisi sudah digunakan." }));
    renderDi(admin);

    const { modal } = await bukaTambah();
    fireEvent.change(modal.getByLabelText("Nama Divisi"), { target: { value: "DIVISI HUKUM" } });
    fireEvent.click(modal.getByRole("button", { name: "Simpan" }));

    expect(await modal.findByText("Nama divisi sudah digunakan.")).toBeInTheDocument();
    expect(modal.getByLabelText("Nama Divisi")).toHaveValue("DIVISI HUKUM");
    expect(divisiAPI.fetchAll).toHaveBeenCalledTimes(1);
  });

  it("ubah: modal terisi data divisi, lalu menyimpan ke divisi itu", async () => {
    divisiAPI.update.mockResolvedValue({});
    renderDi(admin);

    const baris = (await screen.findByText("DIVISI AKUNTANSI")).closest("tr");
    fireEvent.click(within(baris).getByRole("button", { name: "Ubah" }));

    const modal = within(screen.getByRole("dialog", { name: "Ubah Divisi" }));
    expect(modal.getByLabelText("Kode (opsional)")).toHaveValue("AKT");
    expect(modal.getByLabelText("Nama Divisi")).toHaveValue("DIVISI AKUNTANSI");
    expect(modal.getByText("Perubahan nama akan tercatat di riwayat divisi.")).toBeInTheDocument();

    fireEvent.change(modal.getByLabelText("Nama Divisi"), { target: { value: "DIVISI AKUNTANSI PUSAT" } });
    fireEvent.click(modal.getByRole("button", { name: "Simpan" }));

    expect(await screen.findByText("Divisi berhasil diperbarui.")).toBeInTheDocument();
    expect(divisiAPI.update).toHaveBeenCalledWith("dv1", { kode: "AKT", nama: "DIVISI AKUNTANSI PUSAT" });
  });

  it("Batal menutup modal tanpa menyimpan, fokus kembali ke tombol pemicu", async () => {
    renderDi(admin);

    const { tombol, modal } = await bukaTambah();
    fireEvent.click(modal.getByRole("button", { name: "Batal" }));

    expect(screen.queryByRole("dialog", { name: "Tambah Divisi" })).not.toBeInTheDocument();
    expect(divisiAPI.create).not.toHaveBeenCalled();
    expect(tombol).toHaveFocus();
  });

  it("Esc menutup modal, fokus kembali ke tombol pemicu", async () => {
    renderDi(admin);

    const { tombol } = await bukaTambah();
    fireEvent(screen.getByRole("dialog", { name: "Tambah Divisi" }), new Event("cancel", { cancelable: true }));

    expect(screen.queryByRole("dialog", { name: "Tambah Divisi" })).not.toBeInTheDocument();
    expect(tombol).toHaveFocus();
  });

  it("Riwayat tampil di modal, tanpa pindah halaman", async () => {
    divisiAPI.fetchRiwayat.mockResolvedValue([
      { id: 1, berlaku_mulai: "2026-11-02T03:00:00Z", nama_lama: "DIVISI LAMA", nama_baru: "DIVISI AKUNTANSI", pengubah: { name: "Admin Uji" } },
    ]);
    renderDi(admin);

    const baris = (await screen.findByText("DIVISI AKUNTANSI")).closest("tr");
    fireEvent.click(within(baris).getByRole("button", { name: "Riwayat" }));

    const modal = within(screen.getByRole("dialog", { name: "Riwayat Nama Divisi" }));
    expect(await modal.findByText("DIVISI LAMA")).toBeInTheDocument();
  });

  it("Pimpinan hanya melihat: tanpa tombol tambah dan ubah, Riwayat tetap ada", async () => {
    renderDi(pimpinan);

    const baris = (await screen.findByText("DIVISI AKUNTANSI")).closest("tr");
    expect(screen.queryByRole("button", { name: "Tambah Divisi" })).not.toBeInTheDocument();
    expect(within(baris).queryByRole("button", { name: "Ubah" })).not.toBeInTheDocument();
    expect(within(baris).getByRole("button", { name: "Riwayat" })).toBeInTheDocument();
  });
});
