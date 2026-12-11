import { beforeEach, describe, expect, it, vi } from "vitest";
import { useState } from "react";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { MemoryRouter, Outlet, Route, Routes } from "react-router-dom";
import { dataSayaAPI } from "../services/dataSayaAPI";
import { pernyataanAPI } from "../services/pernyataanAPI";
import { permintaanAPI } from "../services/permintaanAPI";
import { katalogAPI } from "../services/katalogAPI";
import { kolomAPI } from "../services/kolomAPI";
import { notifikasiAPI } from "../services/notifikasiAPI";
import { templateUnduhAPI } from "../services/templateUnduhAPI";
import FilterBarisEditor from "../components/FilterBarisEditor";
import { filterLengkap } from "../utils/filterBaris";
import PernyataanModal from "../components/PernyataanModal";
import AgregasiModal from "../components/AgregasiModal";
import LoncengNotifikasi from "../components/LoncengNotifikasi";
import PermintaanSaya from "../pages/PermintaanSaya";
import PermintaanDetail from "../pages/PermintaanDetail";
import Katalog from "../pages/Katalog";

vi.mock("../services/dataSayaAPI", () => ({ dataSayaAPI: { fetchAll: vi.fn(), fetchById: vi.fn(), unduh: vi.fn(), pratinjau: vi.fn(), nilai: vi.fn(), agregasi: vi.fn() } }));
vi.mock("../services/pernyataanAPI", () => ({ pernyataanAPI: { aktif: vi.fn() } }));
vi.mock("../services/permintaanAPI", () => ({ permintaanAPI: { fetchAll: vi.fn(), fetchById: vi.fn(), create: vi.fn(), batalkan: vi.fn(), pratinjau: vi.fn(), setujui: vi.fn(), tolak: vi.fn() } }));
vi.mock("../services/katalogAPI", () => ({ katalogAPI: { fetch: vi.fn() } }));
vi.mock("../services/kolomAPI", () => ({ kolomAPI: { fetchAll: vi.fn(), nilai: vi.fn() } }));
vi.mock("../services/notifikasiAPI", () => ({ notifikasiAPI: { fetchAll: vi.fn(), baca: vi.fn(), bacaSemua: vi.fn() } }));
vi.mock("../services/templateUnduhAPI", () => ({ templateUnduhAPI: { fetchAll: vi.fn(), simpan: vi.fn(), hapus: vi.fn() } }));

const TUJUAN = "Penyusunan daftar wajib lapor LHKPN tahun 2026";
const kosongPaginasi = { data: [], current_page: 1, last_page: 1, from: null, to: null, total: 0 };

beforeEach(() => {
  vi.clearAllMocks();
  dataSayaAPI.pratinjau.mockResolvedValue({ jumlah_baris: 5 });
  dataSayaAPI.nilai.mockResolvedValue(["FUNGSIONAL", "MANAJEMEN ATAS"]);
  templateUnduhAPI.fetchAll.mockResolvedValue([]);
  kolomAPI.nilai.mockResolvedValue({ nilai: [], sinonim: [] });
});

describe("filter baris (FR-131)", () => {
  it("filterLengkap membuang syarat tanpa nilai & kelompok kosong", () => {
    expect(filterLengkap(null)).toBeNull();
    expect(filterLengkap({ atau: [{ label: "", dan: [{ kolom: "jenjang", operator: "sama", nilai: [] }] }] })).toBeNull();
    expect(filterLengkap({ atau: [{ label: "x", dan: [{ kolom: "jenjang", operator: "sama", nilai: ["A"] }, { kolom: "", operator: "sama", nilai: ["B"] }] }] }))
      .toEqual({ atau: [{ label: "x", dan: [{ kolom: "jenjang", operator: "sama", nilai: ["A"] }] }] });
  });

  it("menambah kelompok, memilih nilai dari saran, dan menambah syarat DAN", async () => {
    const muatNilai = vi.fn(() => Promise.resolve(["MANAJEMEN ATAS", "FUNGSIONAL"]));
    function Wadah() {
      const [filter, setFilter] = useState(null);
      return (
        <>
          <FilterBarisEditor filter={filter} onChange={setFilter} muatNilai={muatNilai}
            kolom={[{ kode: "jenjang", nama: "Jenjang" }, { kode: "unit", nama: "Unit" }]} />
          <output data-testid="hasil">{JSON.stringify(filterLengkap(filter))}</output>
        </>
      );
    }
    render(<Wadah />);

    expect(screen.getByText("Semua pegawai ikut dibagikan.")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Tambah batasan" }));
    await waitFor(() => expect(muatNilai).toHaveBeenCalledWith("jenjang"));
    fireEvent.change(screen.getByLabelText("Tambah nilai"), { target: { value: "MANAJEMEN ATAS" } });
    fireEvent.keyDown(screen.getByLabelText("Tambah nilai"), { key: "Enter" });
    fireEvent.click(screen.getByRole("button", { name: "Tambah syarat (DAN)" }));
    fireEvent.change(screen.getAllByLabelText("Kolom")[1], { target: { value: "unit" } });
    fireEvent.change(screen.getAllByLabelText("Operator")[1], { target: { value: "mengandung" } });
    fireEvent.change(screen.getAllByLabelText("Tambah nilai")[1], { target: { value: "pengadaan" } });
    fireEvent.click(screen.getAllByRole("button", { name: "Tambah" })[1]);

    expect(JSON.parse(screen.getByTestId("hasil").textContent)).toEqual({ atau: [{ label: null, dan: [
      { kolom: "jenjang", operator: "sama", nilai: ["MANAJEMEN ATAS"] },
      { kolom: "unit", operator: "mengandung", nilai: ["pengadaan"] },
    ] }] });
  });
});

describe("modal unduh v2: sesuaikan isi file (FR-151)", () => {
  const detail = {
    id: "d1", dataset: { id: "ds1", judul: "Data Pegawai Oktober 2026", periode: "2026-10" }, jumlah_baris: 10,
    kolom: [
      { kode: "nip", nama: "NIP", klasifikasi: "pribadi", samarkan: false, dapat_disaring: false },
      { kode: "jenjang", nama: "Jenjang", klasifikasi: "umum", samarkan: false, dapat_disaring: true },
      { kode: "nik", nama: "Nomor KTP", klasifikasi: "sensitif", samarkan: true, dapat_disaring: false },
    ],
    kolom_tidak_tersedia: [], filter_akses: "(Jenjang = FUNGSIONAL)", ambang_sel_kecil: 5,
  };

  beforeEach(() => {
    dataSayaAPI.fetchById.mockResolvedValue(detail);
    pernyataanAPI.aktif.mockResolvedValue({ id: "t1", versi: 1, isi_id: "Saya menjaga kerahasiaan data.", isi_en: "I keep data confidential." });
    dataSayaAPI.unduh.mockResolvedValue("file.xlsx");
  });

  it("mengirim kolom pilihan & filter; menampilkan cakupan & jumlah baris", async () => {
    render(<PernyataanModal distribusiId="d1" onClose={vi.fn()} onSelesai={vi.fn()} onTidakAktif={vi.fn()} />);

    expect(await screen.findByText("Cakupan data divisi Anda: (Jenjang = FUNGSIONAL)")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: /Sesuaikan isi file/ }));
    expect(await screen.findByText("File akan berisi 5 baris.")).toBeInTheDocument();
    expect(screen.getByText("Tersamar")).toBeInTheDocument();

    fireEvent.click(screen.getByRole("checkbox", { name: /Nomor KTP/ }));
    fireEvent.click(screen.getByRole("button", { name: "Tambah batasan" }));
    fireEvent.change(screen.getByLabelText("Tambah nilai"), { target: { value: "FUNGSIONAL" } });
    fireEvent.keyDown(screen.getByLabelText("Tambah nilai"), { key: "Enter" });
    fireEvent.change(screen.getByLabelText("Tujuan penggunaan data"), { target: { value: TUJUAN } });
    fireEvent.click(screen.getByRole("checkbox", { name: /menyetujui pernyataan kerahasiaan/ }));

    expect(screen.queryByLabelText(/password/i)).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Setuju & Unduh" }));

    await waitFor(() => expect(dataSayaAPI.unduh).toHaveBeenCalledWith("d1", expect.objectContaining({
      kolom: ["nip", "jenjang"],
      filter: { atau: [{ label: null, dan: [{ kolom: "jenjang", operator: "sama", nilai: ["FUNGSIONAL"] }] }] },
    })));
    expect(dataSayaAPI.unduh.mock.calls[0][1]).not.toHaveProperty("password_file");
  });

  it("tanpa penyesuaian, unduhan tidak mengirim kolom/filter", async () => {
    render(<PernyataanModal distribusiId="d1" onClose={vi.fn()} onSelesai={vi.fn()} onTidakAktif={vi.fn()} />);
    fireEvent.change(await screen.findByLabelText("Tujuan penggunaan data"), { target: { value: TUJUAN } });
    fireEvent.click(screen.getByRole("checkbox", { name: /menyetujui pernyataan kerahasiaan/ }));
    fireEvent.click(screen.getByRole("button", { name: "Setuju & Unduh" }));

    await waitFor(() => expect(dataSayaAPI.unduh).toHaveBeenCalled());
    expect(Object.keys(dataSayaAPI.unduh.mock.calls[0][1]).sort()).toEqual(["bahasa", "pernyataan_template_id", "setuju", "tujuan_penggunaan"]);
  });

  it("ringkasan agregat menyembunyikan kelompok kecil", async () => {
    dataSayaAPI.agregasi.mockResolvedValue({
      dimensi: ["jenjang"], ambang: 5, total: 12,
      kelompok: [{ nilai: ["FUNGSIONAL"], jumlah: 10 }, { nilai: ["MANAJEMEN ATAS"], jumlah: null }],
    });
    render(<AgregasiModal distribusiId="d1" onClose={vi.fn()} />);

    fireEvent.click(await screen.findByRole("button", { name: "Hitung" }));
    const tabel = await screen.findByRole("table");
    expect(dataSayaAPI.agregasi).toHaveBeenCalledWith("d1", { dimensi: ["jenjang"] });
    expect(within(tabel).getByText("10")).toBeInTheDocument();
    expect(within(tabel).getByText("< 5")).toBeInTheDocument();
  });
});

describe("notifikasi in-app (FR-140)", () => {
  it("lencana jumlah belum dibaca, teks sesuai jenis, tandai semua dibaca", async () => {
    notifikasiAPI.fetchAll.mockResolvedValue({
      data: [{ id: 1, jenis: "permintaan_disetujui", data: { nomor: 42, jenis: "akses_baru" }, tautan: "/permintaan-saya", dibaca_pada: null, created_at: new Date().toISOString() }],
      jumlah_belum_dibaca: 1,
    });
    notifikasiAPI.bacaSemua.mockResolvedValue({ ditandai: 1 });
    render(<MemoryRouter><LoncengNotifikasi /></MemoryRouter>);

    const tombol = await screen.findByRole("button", { name: "Notifikasi, 1 belum dibaca" });
    fireEvent.click(tombol);
    expect(screen.getByText(/Permintaan #42 \(Akses baru\) disetujui\./)).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Tandai semua dibaca" }));
    await waitFor(() => expect(notifikasiAPI.bacaSemua).toHaveBeenCalled());
  });
});

const katalog = {
  akses: [{ id: "pa1", mode: "recurring", dataset: null, cakupan_baris: "(Jenjang = FUNGSIONAL)", dari_permintaan: false, distribusi_aktif: null,
    kolom: [{ kode: "nip", nama: "NIP", klasifikasi: "pribadi", kategori: "lainnya", keterangan: "Nomor induk pegawai", samarkan: false }] }],
  kesegaran: { judul: "Data Oktober", periode: "2026-10", diterbitkan_pada: "2026-11-03T02:00:00Z" },
  dataset_terbit: [{ id: "ds1", judul: "Data Oktober", periode: "2026-10" }],
};

describe("Katalog Data & Permintaan Saya (FR-150, FR-120)", () => {
  it("katalog menampilkan arti kolom & cakupan; tidak ada daftar kolom di luar kewenangan (v4)", async () => {
    katalogAPI.fetch.mockResolvedValue(katalog);
    render(<MemoryRouter><Katalog /></MemoryRouter>);

    expect(await screen.findByText("Nomor induk pegawai")).toBeInTheDocument();
    expect(screen.getByText("(Jenjang = FUNGSIONAL)")).toBeInTheDocument();
    expect(screen.queryByText(/di luar kewenangan/i)).not.toBeInTheDocument();
    expect(screen.getByRole("heading", { name: "Butuh data lain?" })).toBeInTheDocument();
  });

  it("PIC menulis kebutuhan dengan kata-kata sendiri, tanpa melihat daftar kolom (v4)", async () => {
    permintaanAPI.fetchAll.mockResolvedValue(kosongPaginasi);
    katalogAPI.fetch.mockResolvedValue(katalog);
    dataSayaAPI.fetchAll.mockResolvedValue([]);
    permintaanAPI.create.mockResolvedValue({ id: "p1", nomor: 7 });
    render(<MemoryRouter><PermintaanSaya /></MemoryRouter>);

    fireEvent.click(await screen.findByRole("button", { name: "Ajukan permintaan" }));
    const dialog = within(await screen.findByRole("dialog", { name: "Ajukan permintaan data" }));
    fireEvent.change(await dialog.findByLabelText("Kebutuhan"), { target: { value: "Data LHKPN" } });
    // Tidak ada checklist kolom sama sekali
    expect(dialog.queryAllByRole("checkbox")).toHaveLength(0);

    // Beberapa frasa sekaligus dengan koma
    fireEvent.change(dialog.getByLabelText("Data yang dibutuhkan"), { target: { value: "nama, tgl lahir" } });
    fireEvent.keyDown(dialog.getByLabelText("Data yang dibutuhkan"), { key: "Enter" });
    fireEvent.change(dialog.getByLabelText("Kriteria pegawai (opsional)"), { target: { value: "manager atas" } });
    fireEvent.keyDown(dialog.getByLabelText("Kriteria pegawai (opsional)"), { key: "Enter" });
    fireEvent.click(dialog.getByRole("button", { name: "Hapus nama" }));
    fireEvent.change(dialog.getByLabelText("Tujuan penggunaan"), { target: { value: TUJUAN } });
    fireEvent.click(dialog.getByRole("button", { name: "Kirim permintaan" }));

    expect(await screen.findByText("Permintaan #7 terkirim ke Admin HR.")).toBeInTheDocument();
    expect(permintaanAPI.create).toHaveBeenCalledWith({
      jenis: "akses_baru", tujuan: TUJUAN, kebutuhan: "Data LHKPN",
      kriteria: ["manager atas"], data_diminta: ["tgl lahir"], mode: "sekali", dataset_id: null,
    });
  });
});

describe("tinjauan permintaan oleh Admin (FR-125)", () => {
  const permintaan = {
    id: "p1", nomor: 7, jenis: "akses_baru", status: "menunggu", pemohon: { id: 9, name: "PIC Kepatuhan" }, divisi: { id: "dv1", nama: "DIVISI KEPATUHAN" },
    kebutuhan: "Data LHKPN", kolom_diminta: [], mode: "sekali", tujuan: TUJUAN, created_at: "2026-12-01T03:00:00Z",
    kriteria: ["manager atas"], data_diminta: ["tgl lahir", "golongan darah"],
    saran: {
      kolom: [
        { teks: "tgl lahir", kandidat: [{ id: 5, kode: "birth_date", nama: "Birth date", lembar: "Data Pegawai", klasifikasi: "pribadi", skor: 100 }] },
        { teks: "golongan darah", kandidat: [] },
      ],
      syarat: [{ teks: "manager atas", syarat: [{ kolom: "jenjang", operator: "sama", nilai: ["MANAJEMEN ATAS"], skor: 90 }], tak_terpetakan: [] }],
    },
    rancangan: { kolom: ["nip", "birth_date"], samarkan: [], filter_baris: { atau: [{ label: "manager atas", dan: [{ kolom: "jenjang", operator: "sama", nilai: ["MANAJEMEN ATAS"] }] }] } },
    dataset_acuan: { id: "ds1", judul: "Data Oktober", periode: "2026-10", jumlah_baris: 10 }, jumlah_baris_rancangan: 2,
    kolom_nama: { jenjang: "Jenjang", nip: "NIP" },
  };
  const kolom = [
    { id: 1, kode: "nip", nama: "NIP", klasifikasi: "pribadi", kategori: "lainnya", is_active: true, dapat_difilter: false },
    { id: 3, kode: "jenjang", nama: "Jenjang", klasifikasi: "umum", kategori: "jenjang_posisi", is_active: true, dapat_difilter: true },
    { id: 5, kode: "birth_date", nama: "Birth date", klasifikasi: "pribadi", kategori: "data_pribadi", is_active: true, dapat_difilter: false, alias: [{ nama: "Tanggal Lahir" }] },
  ];
  const renderDetail = (role = "admin_hr") => render(
    <MemoryRouter initialEntries={["/permintaan/p1"]}>
      <Routes>
        <Route element={<Outlet context={{ user: { id: 1, role } }} />}>
          <Route path="/permintaan/:id" element={<PermintaanDetail />} />
          <Route path="/permintaan" element={<p>Kotak</p>} />
        </Route>
      </Routes>
    </MemoryRouter>
  );

  beforeEach(() => {
    permintaanAPI.fetchById.mockResolvedValue(permintaan);
    permintaanAPI.pratinjau.mockResolvedValue({ jumlah_baris: 2, total_baris: 10 });
    kolomAPI.fetchAll.mockResolvedValue(kolom);
  });

  it("menampilkan saran pencocokan; Admin melepas kolom saran, mencari kolom dengan fuzzy, lalu menyetujui", async () => {
    permintaanAPI.setujui.mockResolvedValue({});
    renderDetail();

    const saran = within(await screen.findByRole("region", { name: "Saran pencocokan otomatis" }));
    expect(saran.getByText("Tidak ada kolom yang mirip. Cari manual di daftar kolom di bawah.")).toBeInTheDocument();
    expect(saran.getByText("MANAJEMEN ATAS")).toBeInTheDocument();
    const lahir = saran.getByRole("button", { name: /Birth date/ });
    expect(lahir).toHaveAttribute("aria-pressed", "true");
    expect(screen.getByRole("checkbox", { name: "Birth date" })).toBeChecked();
    // Admin mengurangi kolom saran
    fireEvent.click(lahir);
    expect(screen.getByRole("checkbox", { name: "Birth date" })).not.toBeChecked();
    // Pencarian kolom tahan singkatan: "tgl lahir" menemukan Birth date lewat aliasnya
    fireEvent.change(screen.getByLabelText("Cari kolom…"), { target: { value: "tgl lahir" } });
    expect(screen.getByRole("checkbox", { name: "Birth date" })).toBeInTheDocument();
    expect(screen.queryByRole("checkbox", { name: "Jenjang" })).not.toBeInTheDocument();
    fireEvent.change(screen.getByLabelText("Cari kolom…"), { target: { value: "" } });
    expect(screen.getByText("2 dari 10 pegawai pada Data Oktober (Oktober 2026) memenuhi syarat.")).toBeInTheDocument();
    expect(screen.getByRole("checkbox", { name: "NIP" })).toBeChecked();

    fireEvent.click(screen.getByRole("button", { name: "Setujui" }));
    fireEvent.click(within(await screen.findByRole("dialog", { name: "Setujui permintaan" })).getByRole("button", { name: "Setujui" }));

    await waitFor(() => expect(permintaanAPI.setujui).toHaveBeenCalledWith("p1", {
      kolom_ids: [1], samarkan_ids: [], mode: "sekali", catatan: null,
      filter_baris: { atau: [{ label: "manager atas", dan: [{ kolom: "jenjang", operator: "sama", nilai: ["MANAJEMEN ATAS"] }] }] },
    }));
    expect(await screen.findByText("Kotak")).toBeInTheDocument();
  });

  it("Pimpinan hanya melihat, tanpa tombol keputusan", async () => {
    renderDetail("pimpinan");
    expect(await screen.findByText("Saran pencocokan otomatis")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /Birth date/ })).toBeDisabled();
    expect(screen.queryByRole("button", { name: "Setujui" })).not.toBeInTheDocument();
    expect(kolomAPI.fetchAll).not.toHaveBeenCalled();
  });
});
