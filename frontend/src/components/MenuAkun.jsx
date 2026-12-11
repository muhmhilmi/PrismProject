import { useEffect, useId, useRef, useState } from "react";
import { Link, useLocation, useNavigate } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { LuChevronDown, LuKeyRound, LuLogOut, LuUser } from "react-icons/lu";
import { authAPI } from "../services/authAPI";
import LanguageSwitcher from "./LanguageSwitcher";
import PemilihTema from "./PemilihTema";

// Profil pengguna di header kanan atas: nama & peran, lalu menu Ganti Password & Logout.
// Pola disclosure (tombol + daftar), ditutup dengan Esc, klik di luar, atau pindah halaman.
// Dua huruf awal nama untuk avatar (dekoratif)
const inisial = (nama = "") =>
  nama.trim().split(/\s+/).slice(0, 2).map((kata) => kata[0]?.toUpperCase() ?? "").join("");

export default function MenuAkun({ user }) {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const { pathname } = useLocation();
  const [buka, setBuka] = useState(false);
  const [pathTerakhir, setPathTerakhir] = useState(pathname);
  const wadah = useRef(null);
  const tombol = useRef(null);
  const idMenu = useId();

  // Pindah halaman menutup menu
  if (pathname !== pathTerakhir) {
    setPathTerakhir(pathname);
    setBuka(false);
  }

  useEffect(() => {
    if (!buka) return undefined;
    const klikLuar = (e) => {
      if (!wadah.current?.contains(e.target)) setBuka(false);
    };
    const tekanEsc = (e) => {
      if (e.key === "Escape") {
        setBuka(false);
        tombol.current?.focus();
      }
    };
    document.addEventListener("mousedown", klikLuar);
    document.addEventListener("keydown", tekanEsc);
    return () => {
      document.removeEventListener("mousedown", klikLuar);
      document.removeEventListener("keydown", tekanEsc);
    };
  }, [buka]);

  const handleLogout = async () => {
    await authAPI.logout();
    navigate("/login");
  };

  const itemClass = "flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm hover:bg-utama-muda";

  return (
    <div ref={wadah} className="relative">
      <button ref={tombol} type="button" aria-expanded={buka} aria-controls={idMenu} onClick={() => setBuka((b) => !b)}
        className="flex items-center gap-3 rounded-xl px-2 py-1 text-right hover:bg-utama-muda focus-visible:outline-2 focus-visible:outline-cyan">
        <span className="hidden min-w-0 max-w-[14rem] sm:block">
          <span className="block truncate font-semibold text-tinta">{user.name}</span>
          <span className="block truncate text-xs text-redup">
            {t(`peran.${user.role}`)}{user.divisi && ` · ${user.divisi.nama}`}
          </span>
        </span>
        <span aria-hidden="true" className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-utama to-utama-tua text-sm font-bold text-di-utama ring-2 ring-utama-muda">
          {inisial(user.name) || <LuUser />}
        </span>
        <LuChevronDown aria-hidden="true" className="text-redup" />
        <span className="sr-only">{t("menu.akun")}</span>
      </button>

      <div id={idMenu} hidden={!buka}
        className="absolute right-0 z-40 mt-2 w-64 rounded-kartu border border-garis bg-kartu p-2 shadow-melayang animate-muncul">
        {/* Di ponsel nama & bahasa tidak muat di header, jadi ditampilkan di sini */}
        {buka && (
          <div className="border-b border-garis px-3 pb-3 pt-1 sm:hidden">
            <p className="truncate font-semibold text-tinta">{user.name}</p>
            <p className="truncate text-xs text-redup">{t(`peran.${user.role}`)}{user.divisi && ` · ${user.divisi.nama}`}</p>
            <div className="mt-3"><LanguageSwitcher /></div>
          </div>
        )}
        {/* Tema: di header layar lebar, di sini untuk layar sempit */}
        {buka && (
          <div className="flex items-center justify-between gap-3 border-b border-garis px-3 py-2.5 md:hidden">
            <span className="text-sm text-redup">{t("tema.label")}</span>
            <PemilihTema />
          </div>
        )}
        <Link to="/ganti-password" className={`${itemClass} text-tinta`}>
          <LuKeyRound aria-hidden="true" />
          {t("menu.gantiPassword")}
        </Link>
        <button type="button" onClick={handleLogout} className={`${itemClass} text-bahaya`}>
          <LuLogOut aria-hidden="true" />
          {t("menu.logout")}
        </button>
      </div>
    </div>
  );
}
