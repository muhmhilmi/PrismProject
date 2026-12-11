import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { MemoryRouter, Outlet, Route, Routes, useLocation } from "react-router-dom";
import { authAPI } from "../services/authAPI";
import MainLayout from "../layouts/MainLayout";

vi.mock("../services/authAPI", () => ({ authAPI: { logout: vi.fn() } }));
vi.mock("../services/notifikasiAPI", () => ({ notifikasiAPI: { fetchAll: vi.fn(() => Promise.resolve({ data: [], jumlah_belum_dibaca: 0 })), baca: vi.fn(), bacaSemua: vi.fn() } }));

const user = (role, atribut = {}) => ({ id: 1, name: "Siti Pratiwi", role, divisi: null, must_change_password: false, ...atribut });

function Lokasi() {
  const { pathname, search } = useLocation();
  return <p data-testid="lokasi">{pathname + search}</p>;
}

const renderDi = (u, awal = "/") =>
  render(
    <MemoryRouter initialEntries={[awal]}>
      <Routes>
        <Route element={<Outlet context={{ user: u, setUser: vi.fn() }} />}>
          <Route element={<MainLayout />}>
            <Route path="*" element={<Lokasi />} />
          </Route>
        </Route>
        <Route path="/login" element={<p>Halaman login</p>} />
      </Routes>
    </MemoryRouter>
  );

const menuSidebar = () =>
  within(screen.getByRole("navigation", { name: "Menu utama" })).queryAllByRole("link").map((l) => [l.textContent, l.getAttribute("href")]);

beforeEach(() => vi.clearAllMocks());

describe("sidebar per peran", () => {
  it("Admin HR: 8 menu sejajar (v2: + Permintaan Data), tanpa Pengaturan", () => {
    renderDi(user("admin_hr"));

    expect(menuSidebar()).toEqual([
      ["Dashboard", "/"],
      ["Data Excel", "/dataset"],
      ["Akses Divisi", "/pemberian-akses"],
      ["Permintaan Data", "/permintaan"],
      ["Master Divisi", "/divisi"],
      ["Manajemen User", "/pengguna"],
      ["Template Pernyataan", "/pernyataan"],
      ["Riwayat Aktivitas", "/riwayat-unduhan"],
    ]);
  });

  it("Pimpinan: v2 menambah Permintaan Data (hanya baca)", () => {
    renderDi(user("pimpinan"));

    expect(menuSidebar()).toEqual([
      ["Dashboard", "/"],
      ["Data Excel", "/dataset"],
      ["Akses Divisi", "/pemberian-akses"],
      ["Riwayat Aktivitas", "/audit-log"],
      ["Permintaan Data", "/permintaan"],
      ["Pernyataan Kerahasiaan", "/pernyataan"],
      ["Pengaturan", "/divisi"],
    ]);
  });

  it("PIC: Dashboard, Dataset Tersedia, Katalog Data, Permintaan Saya, Riwayat Unduhan Saya (tanpa tab bagian)", () => {
    renderDi(user("pic_divisi", { divisi: { nama: "DIVISI HUKUM" } }), "/riwayat-unduhan");

    expect(menuSidebar()).toEqual([
      ["Dashboard", "/"], ["Data Siap Unduh", "/data-saya"], ["Hak Data Saya", "/katalog"],
      ["Permintaan Saya", "/permintaan-saya"], ["Riwayat Unduhan Saya", "/riwayat-unduhan"],
    ]);
    expect(screen.getByRole("link", { name: "Riwayat Unduhan Saya" })).toHaveAttribute("aria-current", "page");
    expect(screen.queryByRole("navigation", { name: "Riwayat Aktivitas" })).not.toBeInTheDocument();
    expect(screen.getByText(/PIC Divisi · DIVISI HUKUM/)).toBeInTheDocument();
  });

  it("selama wajib ganti password menu disembunyikan", () => {
    renderDi(user("admin_hr", { must_change_password: true }), "/ganti-password");
    expect(menuSidebar()).toEqual([]);
  });
});

const tabDi = (bagian) => within(screen.getByRole("navigation", { name: bagian })).getAllByRole("link");
const tabAktif = (bagian) => tabDi(bagian).filter((l) => l.getAttribute("aria-current") === "page").map((l) => l.textContent);

describe("tab halaman Admin HR", () => {
  it.each([
    ["/riwayat-unduhan", "Unduhan"],
    ["/audit-log", "Jejak Aktivitas"],
    // Rekap dibuka dari tombol di tab Unduhan
    ["/rekap", "Unduhan"],
  ])("%s: Riwayat Aktivitas punya tab Unduhan, Audit Log & Anomali", (url, aktif) => {
    renderDi(user("admin_hr"), url);

    expect(screen.getByTestId("lokasi")).toHaveTextContent(url);
    expect(screen.getByRole("link", { name: "Riwayat Aktivitas" })).toHaveAttribute("aria-current", "page");
    expect(tabDi("Riwayat Aktivitas").map((l) => l.textContent)).toEqual(["Unduhan", "Jejak Aktivitas", "Unduhan Tak Biasa"]);
    expect(tabAktif("Riwayat Aktivitas")).toEqual([aktif]);
  });

  it.each([
    ["/pemberian-akses", "Akses Divisi"],
    ["/pemberian-akses?tab=distribusi", "Akses Divisi"],
    ["/pemberian-akses/baru", "Akses Divisi"],
    // Master Kolom tidak jadi menu sendiri
    ["/kolom", "Data Excel"],
    ["/dataset/unggah", "Data Excel"],
    ["/divisi", "Master Divisi"],
    ["/pengguna", "Manajemen User"],
    ["/pernyataan", "Template Pernyataan"],
  ])("URL lama %s membuka menu %s tanpa tab di layout", (url, menu) => {
    renderDi(user("admin_hr"), url);

    expect(screen.getByRole("link", { name: menu })).toHaveAttribute("aria-current", "page");
    expect(screen.getAllByRole("navigation")).toHaveLength(1);
  });
});

describe("tab bagian Pimpinan (tidak berubah)", () => {
  it.each([
    ["/pemberian-akses", "Akses Divisi", ["Daftar Akses", "Pembagian Data"], "Daftar Akses"],
    ["/pemberian-akses?tab=distribusi", "Akses Divisi", ["Daftar Akses", "Pembagian Data"], "Pembagian Data"],
    ["/rekap", "Riwayat Aktivitas", ["Jejak Aktivitas", "Riwayat Unduhan", "Rekap", "Unduhan Tak Biasa"], "Rekap"],
  ])("%s di bagian %s", (url, bagian, tab, aktif) => {
    renderDi(user("pimpinan"), url);

    expect(screen.getByRole("link", { name: bagian })).toHaveAttribute("aria-current", "page");
    expect(tabDi(bagian).map((l) => l.textContent)).toEqual(tab);
    // Tepat satu tab aktif (Daftar Akses tidak ikut aktif saat ?tab=distribusi)
    expect(tabAktif(bagian)).toEqual([aktif]);
  });

  it("Pengaturan hanya punya Master Divisi, jadi tab tidak ditampilkan", () => {
    renderDi(user("pimpinan"), "/divisi");

    expect(screen.getByRole("link", { name: "Pengaturan" })).toHaveAttribute("aria-current", "page");
    expect(screen.queryByRole("navigation", { name: "Pengaturan" })).not.toBeInTheDocument();
  });

  it("klik tab Distribusi membuka ?tab=distribusi", () => {
    renderDi(user("pimpinan"), "/pemberian-akses");

    fireEvent.click(screen.getByRole("link", { name: "Pembagian Data" }));

    expect(screen.getByTestId("lokasi")).toHaveTextContent("/pemberian-akses?tab=distribusi");
  });
});

describe("header kanan atas", () => {
  it("menu akun berisi Ganti Password & Logout; Esc menutup dan fokus kembali", async () => {
    authAPI.logout.mockResolvedValue();
    renderDi(user("admin_hr"));
    const tombol = screen.getByRole("button", { name: /Siti Pratiwi.*Admin HR.*Menu akun/ });

    expect(screen.queryByRole("link", { name: "Ganti Password" })).not.toBeInTheDocument();
    fireEvent.click(tombol);
    expect(tombol).toHaveAttribute("aria-expanded", "true");
    expect(screen.getByRole("link", { name: "Ganti Password" })).toHaveAttribute("href", "/ganti-password");

    fireEvent.keyDown(document, { key: "Escape" });
    expect(tombol).toHaveAttribute("aria-expanded", "false");
    expect(tombol).toHaveFocus();

    fireEvent.click(tombol);
    fireEvent.click(screen.getByRole("button", { name: "Logout" }));
    await waitFor(() => expect(screen.getByText("Halaman login")).toBeInTheDocument());
    expect(authAPI.logout).toHaveBeenCalledOnce();
  });

  it("pemilih bahasa ID/EN ada di header", () => {
    renderDi(user("admin_hr"));
    expect(within(screen.getByRole("banner")).getByRole("group", { name: "Bahasa" })).toBeInTheDocument();
  });
});
