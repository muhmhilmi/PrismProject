import {
  LuBookOpen,
  LuInbox,
  LuDatabase,
  LuDownload,
  LuFileCheck,
  LuHistory,
  LuLayoutDashboard,
  LuBuilding2,
  LuNetwork,
  LuSettings,
  LuShieldCheck,
  LuUsers,
} from "react-icons/lu";

// Navigasi utama (sidebar) + tab halaman, disusun per peran karena menu tiap peran berbeda.
// Ini hanya kenyamanan tampilan; otorisasi tetap di backend & RoleGuard.
// URL halaman tidak berubah — menu hanya mengelompokkan halaman yang sudah ada.

const diBawah = (awalan) => (path) => path === awalan || path.startsWith(`${awalan}/`);

const DASHBOARD = { id: "dashboard", label: "menu.dashboard", ikon: LuLayoutDashboard, to: "/", cocok: (path) => path === "/" };
const DATASET = { id: "dataset", label: "menu.dataset", ikon: LuDatabase, to: "/dataset", cocok: diBawah("/dataset") };

const NAVIGASI = {
  admin_hr: [
    DASHBOARD,
    // Master Kolom tidak jadi menu sendiri: dibuka dari tombol "Kelola Kolom" di halaman Dataset
    { ...DATASET, cocok: (path) => diBawah("/dataset")(path) || diBawah("/kolom")(path) },
    { id: "aksesDivisi", label: "menu.aksesDivisi", ikon: LuNetwork, to: "/pemberian-akses", cocok: diBawah("/pemberian-akses") },
    {
      id: "permintaan",
      label: "menu.permintaan",
      ikon: LuInbox,
      to: "/permintaan",
      tab: [
        { label: "menu.kotakPermintaan", to: "/permintaan", cocok: diBawah("/permintaan") },
        { label: "menu.kamus", to: "/kamus", cocok: diBawah("/kamus") },
      ],
    },
    { id: "masterDivisi", label: "menu.masterDivisi", ikon: LuBuilding2, to: "/divisi", cocok: diBawah("/divisi") },
    { id: "manajemenUser", label: "menu.manajemenUser", ikon: LuUsers, to: "/pengguna", cocok: diBawah("/pengguna") },
    { id: "templatePernyataan", label: "menu.templatePernyataan", ikon: LuFileCheck, to: "/pernyataan", cocok: diBawah("/pernyataan") },
    {
      id: "riwayatAktivitas",
      label: "menu.riwayatAktivitas",
      ikon: LuHistory,
      to: "/riwayat-unduhan",
      tab: [
        // Rekap dibuka dari tombol di halaman Unduhan, jadi tetap di bawah tab ini
        { label: "menu.unduhan", to: "/riwayat-unduhan", cocok: (path) => diBawah("/riwayat-unduhan")(path) || diBawah("/rekap")(path) },
        { label: "menu.auditLog", to: "/audit-log", cocok: diBawah("/audit-log") },
        { label: "menu.anomali", to: "/anomali", cocok: diBawah("/anomali") },
      ],
    },
  ],

  pimpinan: [
    DASHBOARD,
    DATASET,
    {
      id: "aksesDivisi",
      label: "menu.aksesDivisi",
      ikon: LuNetwork,
      to: "/pemberian-akses",
      tab: [
        {
          label: "menu.daftarAkses", to: "/pemberian-akses",
          cocok: (path, query) => diBawah("/pemberian-akses")(path) && query.get("tab") !== "distribusi",
        },
        {
          label: "menu.distribusi", to: "/pemberian-akses?tab=distribusi",
          cocok: (path, query) => path === "/pemberian-akses" && query.get("tab") === "distribusi",
        },
      ],
    },
    {
      id: "riwayatAktivitas",
      label: "menu.riwayatAktivitas",
      ikon: LuHistory,
      to: "/audit-log",
      tab: [
        { label: "menu.auditLog", to: "/audit-log", cocok: diBawah("/audit-log") },
        { label: "menu.riwayatUnduhan", to: "/riwayat-unduhan", cocok: diBawah("/riwayat-unduhan") },
        { label: "menu.rekap", to: "/rekap", cocok: diBawah("/rekap") },
        { label: "menu.anomali", to: "/anomali", cocok: diBawah("/anomali") },
      ],
    },
    { id: "permintaan", label: "menu.permintaan", ikon: LuInbox, to: "/permintaan", cocok: diBawah("/permintaan") },
    { id: "pernyataan", label: "menu.pernyataanKerahasiaan", ikon: LuShieldCheck, to: "/pernyataan", cocok: diBawah("/pernyataan") },
    {
      id: "pengaturan",
      label: "menu.pengaturan",
      ikon: LuSettings,
      to: "/divisi",
      tab: [{ label: "menu.masterDivisi", to: "/divisi", cocok: diBawah("/divisi") }],
    },
  ],

  pic_divisi: [
    DASHBOARD,
    { id: "dataSaya", label: "menu.dataSaya", ikon: LuDownload, to: "/data-saya", cocok: diBawah("/data-saya") },
    { id: "katalog", label: "menu.katalog", ikon: LuBookOpen, to: "/katalog", cocok: diBawah("/katalog") },
    { id: "permintaanSaya", label: "menu.permintaanSaya", ikon: LuInbox, to: "/permintaan-saya", cocok: diBawah("/permintaan-saya") },
    { id: "riwayatUnduhan", label: "menu.riwayatUnduhanSaya", ikon: LuHistory, to: "/riwayat-unduhan", cocok: diBawah("/riwayat-unduhan") },
  ],
};

export const menuUntuk = (peran) => NAVIGASI[peran] ?? [];

export const cocokMenu = (item, path, query) =>
  item.tab ? item.tab.some((t) => t.cocok(path, query)) : item.cocok(path, query);
