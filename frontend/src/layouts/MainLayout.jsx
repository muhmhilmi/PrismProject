import { useEffect, useRef, useState } from "react";
import { Link, Outlet, useLocation, useOutletContext } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { LuLifeBuoy, LuMenu, LuX, LuSearch, LuChevronRight } from "react-icons/lu";
import ErrorBoundary from "../components/ErrorBoundary";
import LanguageSwitcher from "../components/LanguageSwitcher";
import LoncengNotifikasi from "../components/LoncengNotifikasi";
import LogoPrism from "../components/LogoPrism";
import MenuAkun from "../components/MenuAkun";
import PemilihTema from "../components/PemilihTema";
import TabHalaman from "../components/TabHalaman";
import { cocokMenu, menuUntuk } from "../navigasi";

// Sidebar desktop hanya memiliki dua keadaan: terbuka penuh atau tersembunyi.
// Tombol hamburger di header menjadi satu-satunya kontrol navigasi.
const KUNCI_SIDEBAR = "prism.sidebarTerbuka";
const sidebarAwal = () => {
  try {
    const tersimpan = window.localStorage.getItem(KUNCI_SIDEBAR);
    if (tersimpan !== null) return tersimpan === "1";
  } catch {
    // Tetap gunakan nilai default bila storage tidak tersedia.
  }
  return true;
};

// Pengelompokan visual saja; URL dan otorisasi tetap mengikuti navigasi berbasis role.
const kelompokMenu = (menu) => {
  const grup = [
    { judul: "WORKSPACE", ids: ["dashboard", "dataset", "dataSaya", "katalog"] },
    { judul: "DATA GOVERNANCE", ids: ["aksesDivisi", "permintaan", "permintaanSaya", "masterDivisi", "manajemenUser", "templatePernyataan", "pernyataan"] },
    { judul: "MONITORING & AUDIT", ids: ["riwayatAktivitas", "riwayatUnduhan"] },
    { judul: "PREFERENSI", ids: ["pengaturan"] },
  ];
  return grup.map((g) => ({ ...g, menu: menu.filter((item) => g.ids.includes(item.id)) })).filter((g) => g.menu.length);
};

function DaftarMenu({ menu, aktifId, onPilih }) {
  const { t } = useTranslation();
  return <div className="space-y-5">
    {kelompokMenu(menu).map((grup) => <section key={grup.judul}>
      <p className="mb-2 px-3 text-[10px] font-bold tracking-[.16em] text-white/40">{grup.judul}</p>
      <div className="space-y-1">{grup.menu.map(({ id, to, label, ikon: Ikon }) => {
        const aktif = aktifId === id;
        return <Link key={id} to={to} onClick={onPilih} aria-current={aktif ? "page" : undefined} 
          className={`group relative flex min-h-10 items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] transition-all duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#32D3EE] ${aktif
            ? "bg-[#123D52] font-semibold text-[#65E3F4] ring-1 ring-inset ring-[#32D3EE]/20 shadow-[inset_3px_0_0_#32D3EE]"
            : "text-white/65 hover:bg-white/[0.06] hover:text-white"}`}>
          <Ikon aria-hidden="true" className={`shrink-0 text-[17px] ${aktif ? "text-[#32D3EE]" : "text-white/55 group-hover:text-white/90"}`} />
          <span className="truncate">{t(label)}</span>
          {aktif && <LuChevronRight aria-hidden="true" className="ml-auto text-sm text-[#32D3EE]/70" />}
        </Link>;
      })}</div>
    </section>)}
  </div>;
}

// Laci menu untuk layar < 1024 px: <dialog> agar fokus terkunci & Esc menutup
function LaciMenu({ buka, onTutup, menu, aktifId }) {
  const { t } = useTranslation();
  const ref = useRef(null);
  useEffect(() => {
    const d = ref.current;
    if (buka && !d.open) d.showModal();
    if (!buka && d.open) d.close();
  }, [buka]);

  return (
    <dialog ref={ref} onCancel={(e) => (e.preventDefault(), onTutup())} onClick={(e) => e.target === ref.current && onTutup()}
      aria-label={t("layout.menu")}
      className="m-0 h-dvh max-h-none w-[min(20rem,85vw)] max-w-none bg-transparent p-0 backdrop:bg-tinta/45 backdrop:backdrop-blur-[2px] lg:hidden">
      {buka && (
        <div className="flex h-full flex-col bg-gradient-to-b from-sidebar to-sidebar-tua text-white animate-laci">
          <div className="flex items-center justify-between gap-3 border-b border-white/10 px-5 py-4">
            <span className="flex items-center gap-3">
              <LogoPrism />
              <span className="text-lg font-extrabold tracking-wide">PRISM</span>
            </span>
            <button type="button" onClick={onTutup} aria-label={t("layout.tutupMenu")}
              className="rounded-lg p-2 text-white/80 hover:bg-kartu/10 hover:text-white focus-visible:outline-2 focus-visible:outline-aksen">
              <LuX aria-hidden="true" className="text-xl" />
            </button>
          </div>
          <nav aria-label={t("menu.label")} className="mt-4 flex-1 space-y-1 overflow-y-auto px-4">
            <DaftarMenu menu={menu} aktifId={aktifId} onPilih={onTutup} />
          </nav>
          <Link to="/bantuan" onClick={onTutup}
            className="m-4 flex items-center gap-3 rounded-xl px-4 py-3 text-white/85 hover:bg-kartu/10 hover:text-white focus-visible:outline-2 focus-visible:outline-aksen">
            <LuLifeBuoy aria-hidden="true" className="text-lg" />
            {t("menu.bantuan")}
          </Link>
        </div>
      )}
    </dialog>
  );
}

export default function MainLayout() {
  const konteks = useOutletContext();
  const { user } = konteks;
  const { pathname, search } = useLocation();
  const { t } = useTranslation();
  const query = new URLSearchParams(search);
  const [sidebarBuka, setSidebarBuka] = useState(sidebarAwal);
  const [laci, setLaci] = useState(false);
  const [cariMenu, setCariMenu] = useState("");
  const [desktopMode, setDesktopMode] = useState(() =>
    typeof window !== "undefined" && typeof window.matchMedia === "function" && window.matchMedia("(min-width: 1024px)").matches
  );

  useEffect(() => {
    if (typeof window.matchMedia !== "function") return undefined;
    const media = window.matchMedia("(min-width: 1024px)");
    const perbaruiMode = () => setDesktopMode(media.matches);
    perbaruiMode();
    media.addEventListener?.("change", perbaruiMode);
    return () => media.removeEventListener?.("change", perbaruiMode);
  }, []);

  const gantiSidebar = () => {
    setSidebarBuka((terbuka) => {
      const berikutnya = !terbuka;
      try {
        window.localStorage.setItem(KUNCI_SIDEBAR, berikutnya ? "1" : "0");
      } catch {
        // Preferensi tetap berlaku selama sesi halaman.
      }
      return berikutnya;
    });
  };

  // Selama wajib ganti password, menu lain disembunyikan karena backend akan menolaknya
  const menuDasar = user.must_change_password ? [] : menuUntuk(user.role);
  const menuTampil = cariMenu.trim()
    ? menuDasar.filter((item) => t(item.label).toLocaleLowerCase().includes(cariMenu.trim().toLocaleLowerCase()))
    : menuDasar;
  const bagianAktif = menuDasar.find((item) => cocokMenu(item, pathname, query));
  // Tab bagian hanya bila ada lebih dari satu halaman yang boleh dibuka peran ini
  const tabBagian = bagianAktif?.tab?.length > 1 ? bagianAktif.tab : null;

  return (
    <div className="min-h-screen flex latar-ruang">
      <a href="#konten-utama"
        className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-xl focus:bg-kartu focus:px-4 focus:py-2 focus:font-semibold focus:text-utama focus:shadow-melayang">
        {t("layout.lewatiKeKonten")}
      </a>

      {/* Sidebar desktop: lebar bertransisi sampai nol; konten otomatis mengambil ruang penuh. */}
      <aside
        id="prism-desktop-sidebar"
        aria-label={t("menu.label")}
        aria-hidden={!sidebarBuka}
        inert={!sidebarBuka}
        className={`sticky top-0 z-20 hidden h-dvh min-w-0 shrink-0 overflow-hidden bg-gradient-to-b from-[#0B2638] via-[#0A3042] to-[#071B2A] text-white shadow-[inset_-1px_0_0_rgb(255_255_255/0.07),8px_0_28px_-18px_rgb(8_47_60/0.45)] lg:flex lg:flex-col transition-[width,flex-basis,opacity] duration-300 ease-[cubic-bezier(0.2,0.8,0.2,1)] motion-reduce:transition-none ${
          sidebarBuka ? "w-[280px] basis-[280px] opacity-100" : "w-0 basis-0 opacity-0"
        }`}
      >
        <div className="flex min-w-[280px] items-center gap-3 border-b border-white/10 px-5 py-5">
          <LogoPrism />
          <span>
            <span className="block text-[17px] font-extrabold tracking-[.12em]">PRISM</span>
            <span className="mt-0.5 block text-[9px] font-semibold uppercase tracking-[.18em] text-white/40">DATA MANAGEMENT</span>
          </span>
        </div>

        <div className="min-w-[280px] px-4 pt-5">
          <div className="flex h-10 items-center gap-2 rounded-xl border border-white/[0.08] bg-white/[0.045] px-3 text-white/50 transition-colors focus-within:border-[#32D3EE]/50 focus-within:bg-white/[0.07]">
            <LuSearch aria-hidden="true" className="shrink-0 text-sm" />
            <input aria-label="Cari navigasi" value={cariMenu} onChange={(e) => setCariMenu(e.target.value)} placeholder="Cari navigasi..." className="min-w-0 flex-1 bg-transparent text-xs text-white outline-none placeholder:text-white/35" />
            {cariMenu && <button type="button" onClick={() => setCariMenu("")} aria-label="Hapus pencarian" className="text-xs text-white/50 hover:text-white">×</button>}
          </div>
        </div>
        <nav aria-label={t("menu.label")} className="mt-5 min-w-[280px] flex-1 overflow-y-auto px-4 pb-4">
          <DaftarMenu menu={menuTampil} aktifId={bagianAktif?.id} />
        </nav>

        <div className="min-w-[280px] border-t border-white/[0.08] px-4 py-3">
          <div className="mb-2 flex items-center gap-3 rounded-xl bg-white/[0.045] px-3 py-2.5">
            <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#123D52] text-xs font-bold text-[#65E3F4]">{(user.name || "A").slice(0, 1).toUpperCase()}</div>
            <div className="min-w-0 flex-1"><p className="truncate text-xs font-semibold text-white/90">{user.name || "Pengguna PRISM"}</p><p className="truncate text-[10px] text-white/40">{String(user.role || "").replaceAll("_", " ")}</p></div>
          </div>
          <Link to="/bantuan" className="flex items-center gap-3 rounded-xl px-3 py-2.5 text-xs text-white/55 transition hover:bg-white/[0.06] hover:text-white"><LuLifeBuoy className="text-base" />Pusat Bantuan</Link>
        </div>
      </aside>

      <div className="flex-1 min-w-0 flex flex-col">
        <header className="sticky top-0 z-30 flex items-center justify-between gap-3 border-b border-garis/80 bg-kartu/85 px-4 py-3 shadow-[0_8px_24px_-18px_rgb(14_58_74/0.5)] backdrop-blur-md supports-[backdrop-filter]:bg-kartu/65 sm:px-6 xl:px-8">
          <div className="flex min-w-0 items-center gap-3">
            {menuTampil.length > 0 && (
              <button
                type="button"
                onClick={() => {
                  if (desktopMode) gantiSidebar();
                  else setLaci(true);
                }}
                aria-label={t(desktopMode && sidebarBuka ? "layout.tutupMenu" : "layout.bukaMenu")}
                aria-expanded={desktopMode ? sidebarBuka : laci}
                aria-controls={desktopMode ? "prism-desktop-sidebar" : undefined}
                title={t(desktopMode && sidebarBuka ? "layout.tutupMenu" : "layout.bukaMenu")}
                className="-ml-1 inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-tinta transition-all duration-200 hover:bg-utama-muda hover:text-utama focus-visible:outline-2 focus-visible:outline-cyan active:scale-95"
              >
                <LuMenu aria-hidden="true" className="text-[23px]" />
              </button>
            )}
            <span className="flex items-center gap-2 lg:hidden">
              <LogoPrism varian="teal" ukuran="sm" />
              <span className="font-extrabold tracking-wide text-tinta">PRISM</span>
            </span>
            {/* Remah roti: bagian yang sedang dibuka (judul halaman ada di konten) */}
            <p className="hidden min-w-0 items-center gap-2 truncate text-sm lg:flex">
              <span className="font-semibold text-tinta">PRISM</span>
              {bagianAktif && (
                <>
                  <span aria-hidden="true" className="text-garis">/</span>
                  <span className="truncate text-redup">{t(bagianAktif.label)}</span>
                </>
              )}
            </p>
          </div>
          <div className="flex shrink-0 items-center gap-1.5 sm:gap-3">
            <span className="hidden md:block"><PemilihTema /></span>
            <span className="hidden sm:block"><LanguageSwitcher /></span>
            {!user.must_change_password && (
              <Link to="/bantuan" aria-label={t("menu.bantuan")} title={t("menu.bantuan")}
                className="rounded-xl p-2 text-redup transition-colors hover:bg-utama-muda hover:text-utama focus-visible:outline-2 focus-visible:outline-cyan">
                <LuLifeBuoy aria-hidden="true" className="text-xl" />
              </Link>
            )}
            {!user.must_change_password && <LoncengNotifikasi />}
            <span aria-hidden="true" className="hidden h-8 w-px bg-garis sm:block" />
            <MenuAkun user={user} />
          </div>
        </header>
        <LaciMenu buka={laci} onTutup={() => setLaci(false)} menu={menuTampil} aktifId={bagianAktif?.id} />

        <main id="konten-utama" tabIndex={-1} className="w-full min-w-0 flex-1 px-4 py-5 focus:outline-none sm:px-6 sm:py-7 xl:px-8 2xl:px-10">
          <div className="mx-auto w-full max-w-[1720px] min-w-0">
            {tabBagian && (
              <TabHalaman label={t(bagianAktif.label)}
                items={tabBagian.map((tab) => ({ to: tab.to, label: t(tab.label), aktif: tab.cocok(pathname, query) }))} />
            )}
            <ErrorBoundary key={pathname} description={t("error.server500")}>
              <div key={pathname} className="w-full min-w-0 animate-muncul">
                <Outlet context={konteks} />
              </div>
            </ErrorBoundary>
          </div>
        </main>
      </div>
    </div>
  );
}
