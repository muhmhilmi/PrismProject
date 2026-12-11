import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { authAPI } from "../services/authAPI";
import { datasetAPI } from "../services/datasetAPI";
import { kolomAPI } from "../services/kolomAPI";
import { rekapAPI } from "../services/rekapAPI";
import ProtectedRoute from "../components/ProtectedRoute";
import MainLayout from "../layouts/MainLayout";
import Beranda from "../pages/Beranda";
import GantiPassword from "../pages/auth/GantiPassword";

vi.mock("../services/authAPI", () => ({
  authAPI: { me: vi.fn(), gantiPassword: vi.fn(), logout: vi.fn() },
}));
// Dashboard Admin HR memuat data ini; tanpa mock, test benar-benar mencoba request jaringan
vi.mock("../services/datasetAPI", () => ({ datasetAPI: { fetchAll: vi.fn() } }));
vi.mock("../services/kolomAPI", () => ({ kolomAPI: { fetchAll: vi.fn() } }));
vi.mock("../services/rekapAPI", () => ({ rekapAPI: { beranda: vi.fn() } }));

const userBaru = { id: 5, name: "Budi Baru", role: "admin_hr", divisi: null, must_change_password: true };

// Susunan route sama seperti App.jsx
const renderAplikasi = (awal = "/") =>
  render(
    <MemoryRouter initialEntries={[awal]}>
      <Routes>
        <Route element={<ProtectedRoute />}>
          <Route element={<MainLayout />}>
            <Route path="/" element={<Beranda />} />
            <Route path="/ganti-password" element={<GantiPassword />} />
            <Route path="/divisi" element={<p>Halaman divisi</p>} />
          </Route>
        </Route>
        <Route path="/login" element={<p>Halaman login</p>} />
      </Routes>
    </MemoryRouter>
  );

const isiForm = (lama, baru, ulangi = baru) => {
  fireEvent.change(screen.getByLabelText("Password lama"), { target: { value: lama } });
  fireEvent.change(screen.getByLabelText("Password baru"), { target: { value: baru } });
  fireEvent.change(screen.getByLabelText("Ulangi password baru"), { target: { value: ulangi } });
  fireEvent.click(screen.getByRole("button", { name: "Simpan Password" }));
};

beforeEach(() => {
  vi.clearAllMocks();
  datasetAPI.fetchAll.mockResolvedValue({ data: [] });
  kolomAPI.fetchAll.mockResolvedValue([]);
  rekapAPI.beranda.mockResolvedValue({
    statistik: { dataset_terbit: 0, divisi_berakses: 0, contoh_divisi: [], unduhan_7_hari: 0 },
    aktivitas: [],
  });
});

describe("akses saat wajib ganti password", () => {
  it("dari halaman mana pun diarahkan ke Ganti Password, tanpa menu fitur lain (J-01)", async () => {
    authAPI.me.mockResolvedValue(userBaru);
    renderAplikasi("/divisi");

    expect(await screen.findByRole("heading", { name: "Ganti Password" })).toBeInTheDocument();
    expect(screen.getByText(/Anda wajib mengganti password/)).toBeInTheDocument();
    expect(screen.queryByText("Halaman divisi")).not.toBeInTheDocument();
    expect(screen.queryByRole("link", { name: "Dashboard" })).not.toBeInTheDocument();
  });

  it("setelah password diganti, diarahkan ke beranda dengan pesan sukses dan menu kembali tampil", async () => {
    authAPI.me.mockResolvedValue(userBaru);
    authAPI.gantiPassword.mockResolvedValue({ ...userBaru, must_change_password: false });
    renderAplikasi("/");
    await screen.findByRole("heading", { name: "Ganti Password" });

    isiForm("Sementara2026", "PasswordBaru2026");

    expect(await screen.findByText("Password berhasil diganti.")).toBeInTheDocument();
    expect(screen.getByRole("heading", { name: "Halo, Budi Baru" })).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Dashboard" })).toBeInTheDocument();
    expect(authAPI.gantiPassword).toHaveBeenCalledWith({
      password_lama: "Sementara2026",
      password: "PasswordBaru2026",
      password_confirmation: "PasswordBaru2026",
    });
  });

  it("konfirmasi yang berbeda ditolak sebelum dikirim ke server", async () => {
    authAPI.me.mockResolvedValue(userBaru);
    renderAplikasi("/ganti-password");
    await screen.findByRole("heading", { name: "Ganti Password" });

    isiForm("Sementara2026", "PasswordBaru2026", "PasswordLain2026");

    expect(await screen.findByText("Konfirmasi password baru tidak sama.")).toBeInTheDocument();
    expect(authAPI.gantiPassword).not.toHaveBeenCalled();
  });

  it("pesan error dari server ditampilkan dan isi password dikosongkan", async () => {
    authAPI.me.mockResolvedValue(userBaru);
    authAPI.gantiPassword.mockRejectedValue({
      response: { status: 422, data: { errors: { password_lama: ["Password salah."] } } },
    });
    renderAplikasi("/ganti-password");
    await screen.findByRole("heading", { name: "Ganti Password" });

    isiForm("salah-ketik", "PasswordBaru2026");

    expect(await screen.findByText("Password salah.")).toBeInTheDocument();
    expect(screen.getByLabelText("Password lama")).toHaveValue("");
  });
});

describe("ProtectedRoute", () => {
  it("akun biasa membuka halaman yang diminta dan bisa membuka Ganti Password dari menu", async () => {
    authAPI.me.mockResolvedValue({ ...userBaru, must_change_password: false });
    renderAplikasi("/divisi");

    expect(await screen.findByText("Halaman divisi")).toBeInTheDocument();
    // Ganti Password ada di menu akun (header kanan atas)
    fireEvent.click(screen.getByRole("button", { name: /Menu akun/ }));
    expect(screen.getByRole("link", { name: "Ganti Password" })).toHaveAttribute("href", "/ganti-password");
  });

  it("tamu diarahkan ke halaman login", async () => {
    authAPI.me.mockRejectedValue({ response: { status: 401 } });
    renderAplikasi("/");

    await waitFor(() => expect(screen.getByText("Halaman login")).toBeInTheDocument());
  });
});
