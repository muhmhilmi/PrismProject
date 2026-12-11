import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { MemoryRouter, Outlet, Route, Routes } from "react-router-dom";
import { userAPI } from "../services/userAPI";
import { divisiAPI } from "../services/divisiAPI";
import Pengguna from "../pages/Pengguna";

vi.mock("../services/userAPI", () => ({
  userAPI: { fetchAll: vi.fn(), create: vi.fn(), update: vi.fn(), setStatus: vi.fn(), resetPassword: vi.fn() },
}));
vi.mock("../services/divisiAPI", () => ({ divisiAPI: { fetchAll: vi.fn() } }));

const adminLogin = { id: 1, name: "Admin Uji", role: "admin_hr" };

const daftarUser = [
  { id: 1, name: "Admin Uji", email: "admin@contoh.test", role: "admin_hr", is_active: true,
    must_change_password: false, last_login_at: null, divisi: null },
  { id: 2, name: "Siti PIC", email: "siti@contoh.test", role: "pic_divisi", is_active: true,
    must_change_password: true, last_login_at: null, divisi: { id: "d1", nama: "DIVISI KEUANGAN" } },
];

const paginator = (data) => ({ data, current_page: 1, last_page: 1, from: 1, to: data.length, total: data.length });

const renderHalaman = () =>
  render(
    <MemoryRouter>
      <Routes>
        <Route element={<Outlet context={{ user: adminLogin }} />}>
          <Route path="/" element={<Pengguna />} />
        </Route>
      </Routes>
    </MemoryRouter>
  );

const barisDari = async (nama) => (await screen.findByText(nama)).closest("tr");

beforeEach(() => {
  vi.clearAllMocks();
  userAPI.fetchAll.mockResolvedValue(paginator(daftarUser));
  divisiAPI.fetchAll.mockResolvedValue([
    { id: "d1", nama: "DIVISI KEUANGAN", is_active: true },
    { id: "d2", nama: "DIVISI LAMA", is_active: false },
  ]);
});

describe("halaman Pengguna", () => {
  it("menampilkan akun beserta tanda wajib ganti password, tanpa aksi berbahaya untuk akun sendiri", async () => {
    renderHalaman();

    const barisSendiri = await barisDari("Admin Uji");
    expect(within(barisSendiri).getByText("(Anda)")).toBeInTheDocument();
    expect(within(barisSendiri).queryByRole("button", { name: "Nonaktifkan" })).not.toBeInTheDocument();
    expect(within(barisSendiri).queryByRole("button", { name: "Reset Password" })).not.toBeInTheDocument();

    const barisSiti = await barisDari("Siti PIC");
    expect(within(barisSiti).getByText("Wajib ganti password")).toBeInTheDocument();
    expect(within(barisSiti).getByRole("button", { name: "Nonaktifkan" })).toBeInTheDocument();
  });

  it("form tambah hanya meminta divisi untuk PIC, hanya divisi aktif, dan mengirim data yang benar", async () => {
    userAPI.create.mockResolvedValue({});
    renderHalaman();
    await screen.findByText("Siti PIC");

    fireEvent.click(screen.getByRole("button", { name: "Tambah Pengguna" }));
    const form = within(screen.getByRole("dialog", { name: "Tambah Pengguna" }));
    expect(form.queryByLabelText("Divisi")).not.toBeInTheDocument();

    fireEvent.change(form.getByLabelText("Peran"), { target: { value: "pic_divisi" } });
    const pilihanDivisi = within(form.getByLabelText("Divisi")).getAllByRole("option").map((o) => o.textContent);
    expect(pilihanDivisi).toEqual(["Pilih divisi", "DIVISI KEUANGAN"]);

    fireEvent.change(form.getByLabelText("Nama lengkap"), { target: { value: "Budi Baru" } });
    fireEvent.change(form.getByLabelText("Email"), { target: { value: "budi@contoh.test" } });
    fireEvent.change(form.getByLabelText("Divisi"), { target: { value: "d1" } });
    fireEvent.change(form.getByLabelText("Password awal"), { target: { value: "Sementara2026" } });
    fireEvent.change(form.getByLabelText("Ulangi password awal"), { target: { value: "Sementara2026" } });
    fireEvent.click(form.getByRole("button", { name: "Simpan" }));

    await screen.findByText("Pengguna berhasil ditambahkan. Password wajib diganti saat login pertama.");
    expect(userAPI.create).toHaveBeenCalledWith({
      name: "Budi Baru",
      email: "budi@contoh.test",
      role: "pic_divisi",
      divisi_id: "d1",
      password: "Sementara2026",
      password_confirmation: "Sementara2026",
    });
    // Pesan sukses muncul lebih dulu; pemuatan ulang berjalan di effect sesudahnya
    await waitFor(() => expect(userAPI.fetchAll).toHaveBeenCalledTimes(2));
  });

  it("pesan error dari server tampil di dalam form dan form tetap terbuka", async () => {
    userAPI.create.mockRejectedValue({ response: { status: 422, data: { errors: { email: ["Email sudah digunakan."] } } } });
    renderHalaman();
    await screen.findByText("Siti PIC");

    fireEvent.click(screen.getByRole("button", { name: "Tambah Pengguna" }));
    const dialog = screen.getByRole("dialog", { name: "Tambah Pengguna" });
    fireEvent.submit(dialog.querySelector("form"));

    expect(await within(dialog).findByText("Email sudah digunakan.")).toBeInTheDocument();
    expect(screen.getByRole("dialog", { name: "Tambah Pengguna" })).toBeInTheDocument();
  });

  it("menonaktifkan akun hanya setelah dikonfirmasi", async () => {
    userAPI.setStatus.mockResolvedValue({});
    renderHalaman();

    fireEvent.click(within(await barisDari("Siti PIC")).getByRole("button", { name: "Nonaktifkan" }));
    expect(userAPI.setStatus).not.toHaveBeenCalled();

    const dialog = within(screen.getByRole("dialog", { name: "Nonaktifkan Akun" }));
    fireEvent.click(dialog.getByRole("button", { name: "Nonaktifkan" }));

    await waitFor(() => expect(userAPI.setStatus).toHaveBeenCalledWith(2, false));
  });

  it("filter peran dikirim ke server dan kembali ke halaman pertama", async () => {
    renderHalaman();
    await screen.findByText("Siti PIC");

    fireEvent.change(screen.getByLabelText("Filter peran"), { target: { value: "pimpinan" } });

    await waitFor(() =>
      expect(userAPI.fetchAll).toHaveBeenLastCalledWith(expect.objectContaining({ role: "pimpinan", page: 1 }))
    );
  });
});
