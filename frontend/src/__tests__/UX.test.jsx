import { beforeEach, describe, expect, it, vi } from "vitest";
import { act, fireEvent, render, screen, within } from "@testing-library/react";
import { MemoryRouter, Outlet, Route, Routes } from "react-router-dom";
import { PenyediaToast } from "../components/Toast";
import { useToast } from "../utils/toast";
import Istilah from "../components/Istilah";
import MainLayout from "../layouts/MainLayout";
import PanduanPeran from "../components/beranda/PanduanPeran";
import Bantuan from "../pages/Bantuan";
import PernyataanModal from "../components/PernyataanModal";
import { dataSayaAPI } from "../services/dataSayaAPI";
import { pernyataanAPI } from "../services/pernyataanAPI";

vi.mock("../services/authAPI", () => ({ authAPI: { logout: vi.fn() } }));
vi.mock("../services/dataSayaAPI", () => ({ dataSayaAPI: { fetchById: vi.fn(), unduh: vi.fn() } }));
vi.mock("../services/pernyataanAPI", () => ({ pernyataanAPI: { aktif: vi.fn() } }));

const pic = { id: 3, name: "Siti Rahmawati", role: "pic_divisi", divisi: { nama: "DIVISI HUKUM" }, must_change_password: false };

const denganPengguna = (elemen, user = pic) =>
  render(
    <MemoryRouter initialEntries={["/"]}>
      <PenyediaToast>
        <Routes>
          <Route element={<Outlet context={{ user, setUser: vi.fn() }} />}>
            <Route path="*" element={elemen} />
          </Route>
        </Routes>
      </PenyediaToast>
    </MemoryRouter>
  );

beforeEach(() => {
  vi.clearAllMocks();
  window.localStorage.clear();
});

describe("toast", () => {
  function Pemicu() {
    const toast = useToast();
    return <button type="button" onClick={() => toast({ judul: "Akses divisi disimpan", pesan: "DIVISI HUKUM", durasi: 1000 })}>Simpan</button>;
  }

  it("muncul di wilayah aria-live, hilang sendiri, dan bisa ditutup", () => {
    vi.useFakeTimers();
    render(<PenyediaToast><Pemicu /></PenyediaToast>);

    fireEvent.click(screen.getByRole("button", { name: "Simpan" }));
    expect(screen.getByText("Akses divisi disimpan").closest("[aria-live]")).toHaveAttribute("aria-live", "polite");
    act(() => vi.advanceTimersByTime(1100));
    expect(screen.queryByText("Akses divisi disimpan")).not.toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: "Simpan" }));
    fireEvent.click(screen.getByRole("button", { name: "Tutup" }));
    expect(screen.queryByText("Akses divisi disimpan")).not.toBeInTheDocument();
    vi.useRealTimers();
  });

  it("tanpa provider, useToast tidak melempar galat", () => {
    render(<Pemicu />);
    expect(() => fireEvent.click(screen.getByRole("button", { name: "Simpan" }))).not.toThrow();
  });
});

describe("penjelasan istilah", () => {
  it("klik membuka penjelasan bahasa sehari-hari, Esc menutupnya", () => {
    render(<p>Mode: <Istilah kunci="otomatis">Otomatis tiap bulan</Istilah></p>);

    const tombol = screen.getByRole("button", { name: "Otomatis tiap bulan" });
    expect(tombol).toHaveAttribute("aria-expanded", "false");
    fireEvent.click(tombol);
    expect(tombol).toHaveAttribute("aria-expanded", "true");
    expect(screen.getByRole("note")).toHaveTextContent(/menerima data baru setiap bulan/);

    fireEvent.keyDown(document, { key: "Escape" });
    expect(screen.queryByRole("note")).not.toBeInTheDocument();
  });

  it("tanpa teks, tampil sebagai ikon ? dengan nama yang terbaca", () => {
    render(<Istilah kunci="samarkan" />);
    fireEvent.click(screen.getByRole("button", { name: "Apa itu Disamarkan?" }));
    expect(screen.getByRole("note")).toHaveTextContent(/08\*+38/);
  });
});

describe("menu di ponsel", () => {
  it("tombol menu membuka laci berisi menu peran & Bantuan; memilih menu menutupnya", () => {
    denganPengguna(<MainLayout />);

    // Saat laci tertutup hanya ada satu navigasi (sidebar layar lebar)
    expect(screen.getAllByRole("navigation", { name: "Menu utama" })).toHaveLength(1);
    fireEvent.click(screen.getByRole("button", { name: "Buka menu" }));

    const laci = within(screen.getByRole("dialog", { name: "Menu" }));
    expect(laci.getByRole("link", { name: "Data Siap Unduh" })).toHaveAttribute("href", "/data-saya");
    expect(laci.getByRole("link", { name: "Bantuan" })).toHaveAttribute("href", "/bantuan");

    fireEvent.click(laci.getByRole("link", { name: "Hak Data Saya" }));
    expect(screen.queryByRole("dialog", { name: "Menu" })).not.toBeInTheDocument();
  });

  it("header punya tautan Bantuan", () => {
    denganPengguna(<MainLayout />);
    expect(screen.getAllByRole("link", { name: "Bantuan" })[0]).toHaveAttribute("href", "/bantuan");
  });
});

describe("panduan Mulai dari sini", () => {
  it("terbuka pertama kali, bisa disembunyikan, dan pilihan diingat", () => {
    const { unmount } = denganPengguna(<PanduanPeran peran="pic_divisi" />);

    expect(screen.getByText("Tulis tujuan & setujui pernyataan")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Ajukan" })).toHaveAttribute("href", "/permintaan-saya?baru=1");
    fireEvent.click(screen.getByRole("button", { name: /Sembunyikan panduan/ }));
    expect(screen.queryByText("Tulis tujuan & setujui pernyataan")).not.toBeInTheDocument();
    unmount();

    denganPengguna(<PanduanPeran peran="pic_divisi" />);
    expect(screen.getByRole("button", { name: /Tampilkan panduan/ })).toHaveAttribute("aria-expanded", "false");
  });

  it("halaman Bantuan memuat cara pakai, istilah yang bisa dicari, tanya-jawab, dan menampilkan lagi panduan", () => {
    window.localStorage.setItem("prism.panduanTersembunyi.pic_divisi", "1");
    denganPengguna(<Bantuan />);

    expect(screen.getByRole("heading", { name: "Cara memakai PRISM sebagai PIC Divisi" })).toBeInTheDocument();
    fireEvent.change(screen.getByRole("searchbox", { name: "Cari istilah…" }), { target: { value: "bintang" } });
    const istilah = within(screen.getByRole("region", { name: "Arti istilah" }));
    expect(istilah.getByText("Disamarkan")).toBeInTheDocument();
    expect(istilah.queryByText("Masa unduh")).not.toBeInTheDocument();
    expect(screen.getByText("Kenapa tombol Unduh tidak ada?")).toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: "Tampilkan lagi panduan di Dashboard" }));
    expect(window.localStorage.getItem("prism.panduanTersembunyi.pic_divisi")).toBeNull();
    expect(screen.getByText("Panduan akan tampil lagi di Dashboard.")).toBeInTheDocument();
  });
});

describe("dialog unduh menjelaskan apa yang masih kurang", () => {
  it("menampilkan syarat yang belum terpenuhi dan mencentangnya saat terpenuhi", async () => {
    pernyataanAPI.aktif.mockResolvedValue({ id: "t1", versi: 1, isi_id: "Saya menyatakan menjaga kerahasiaan.", isi_en: "I declare." });
    dataSayaAPI.fetchById.mockResolvedValue({
      id: "d1", dataset: { judul: "Data Pegawai Oktober 2026", periode: "2026-10" }, jumlah_baris: 10,
      kolom: [{ kode: "nip", nama: "NIP", klasifikasi: "pribadi" }], kolom_tidak_tersedia: [],
    });
    render(<PernyataanModal distribusiId="d1" onClose={vi.fn()} onSelesai={vi.fn()} onTidakAktif={vi.fn()} />);
    const dialog = within(await screen.findByRole("dialog"));

    expect(dialog.getByRole("heading", { name: "Untuk apa data ini dipakai?" })).toBeInTheDocument();
    expect(dialog.getByText(/Lengkapi dulu:/)).toHaveTextContent("Minimal 20 karakter · Minimal 3 kata berbeda · Centang persetujuan di bawah");

    fireEvent.change(dialog.getByLabelText("Tujuan penggunaan data"), { target: { value: "Analisis kebutuhan pelatihan pegawai baru" } });
    expect(dialog.getByText(/Lengkapi dulu:/)).toHaveTextContent(/^Lengkapi dulu: Centang persetujuan di bawah$/);
    const syarat = within(dialog.getByRole("list", { name: /Minimal 20 karakter/ }));
    expect(syarat.getAllByRole("listitem").every((li) => li.classList.contains("text-sukses"))).toBe(true);

    fireEvent.click(dialog.getByLabelText(/menyetujui pernyataan/));
    expect(dialog.queryByText(/Lengkapi dulu:/)).not.toBeInTheDocument();
    expect(dialog.getByRole("button", { name: "Setuju & Unduh" })).toBeEnabled();
  });
});
