import { Outlet } from "react-router-dom";
import { Trans, useTranslation } from "react-i18next";
import { LuClipboardCheck, LuColumns3, LuFilePen, LuShieldCheck } from "react-icons/lu";
import LanguageSwitcher from "../components/LanguageSwitcher";
import LogoPrism from "../components/LogoPrism";
import PemilihTema from "../components/PemilihTema";
import Prisma3D from "../components/tiga/Prisma3D";

const TAHUN = new Date().getFullYear();

// Fitur yang ditonjolkan di halaman login — hanya yang benar-benar ada di PRISM
const FITUR = [
  { kunci: "kolom", ikon: LuColumns3 },
  { kunci: "audit", ikon: LuClipboardCheck },
  { kunci: "pernyataan", ikon: LuFilePen },
];

// Halaman masuk (desain tim 2026-11): pengenalan singkat PRISM + kartu login (Outlet)
export default function AuthLayout() {
  const { t } = useTranslation();

  return (
    <div className="min-h-screen flex flex-col bg-latar">
      <header className="flex items-center justify-between gap-4 border-b border-garis bg-kartu px-6 md:px-10 py-3">
        <div className="flex items-center gap-4">
          <span className="flex items-center gap-3">
            <LogoPrism varian="teal" ukuran="sm" />
            <span>
              <span className="block font-extrabold tracking-wide text-tinta">PRISM</span>
              <span className="block text-xs text-redup">PT PLN (Persero)</span>
            </span>
          </span>
          <span aria-hidden="true" className="hidden md:block h-8 w-px bg-garis" />
          <p className="hidden md:flex items-center gap-2 text-sm text-redup">
            <LuShieldCheck aria-hidden="true" className="text-utama" />
            {t("auth.portal")}
          </p>
        </div>
        <div className="flex items-center gap-2">
          <PemilihTema />
          <LanguageSwitcher />
        </div>
      </header>

      <main className="flex-1 latar-ruang px-4 py-8 sm:px-6 md:px-10 md:py-10">
        {/* Layar lebar: perkenalan kiri, formulir kanan. Ponsel: judul singkat → formulir → fitur */}
        <div className="mx-auto grid max-w-6xl gap-8 lg:grid-cols-[minmax(0,1fr)_27rem] lg:gap-x-12">
          <div className="lg:col-start-1">
            <p className="inline-flex items-center gap-2 rounded-full border border-garis bg-kartu/80 px-4 py-1.5 text-xs font-semibold text-tinta">
              <span aria-hidden="true" className="h-2 w-2 rounded-full bg-sukses" />
              {t("auth.lencana")}
            </p>

            {/* Di ponsel logo sudah ada di header; formulir login didahulukan */}
            <div className="mt-6 hidden items-center gap-4 sm:flex">
              <LogoPrism varian="teal" ukuran="lg" />
              <div>
                <h1 className="text-4xl font-extrabold tracking-tight">PRISM</h1>
                <p className="text-xs uppercase tracking-wider text-redup">Personnel Records Information Sharing &amp; Management</p>
              </div>
            </div>

            <p className="mt-5 text-2xl md:text-4xl font-extrabold leading-tight text-tinta">
              <Trans i18nKey="auth.judul" components={{ sorot: <span className="text-cyan" /> }} />
            </p>
            <p className="mt-3 hidden max-w-4xl text-redup sm:block">{t("auth.deskripsi")}</p>
            {/* Lambang: satu data sumber dipecah ke banyak divisi */}
            <div className="panel-pembuka mt-6 hidden lg:block">
              <Prisma3D />
            </div>
          </div>

          <div className="lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:self-center">
            <Outlet />
          </div>

          <ul className="grid grid-cols-1 gap-4 sm:grid-cols-3 lg:col-start-1">
            {FITUR.map(({ kunci, ikon: Ikon }) => (
              <li key={kunci} className="kartu kartu-angkat p-5">
                <span aria-hidden="true" className="ikon-timbul h-9 w-9 text-base">
                  <Ikon />
                </span>
                <h2 className="mt-3 text-sm font-bold">{t(`auth.fitur.${kunci}.judul`)}</h2>
                <p className="mt-1 text-xs leading-relaxed text-redup">{t(`auth.fitur.${kunci}.isi`)}</p>
              </li>
            ))}
          </ul>
        </div>
      </main>

      <footer className="flex items-center gap-2 border-t border-garis bg-kartu px-6 md:px-10 py-4 text-sm text-redup">
        <span aria-hidden="true" className="h-2 w-2 rounded-full bg-sukses" />
        {t("auth.hakCipta", { tahun: TAHUN })}
      </footer>
    </div>
  );
}
