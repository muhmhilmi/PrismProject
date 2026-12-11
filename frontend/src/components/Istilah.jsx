import { useEffect, useId, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { LuCircleHelp } from "react-icons/lu";

// Penjelasan istilah dalam bahasa sehari-hari, langsung di tempat istilah itu dipakai.
//   <Istilah kunci="otomatis">Otomatis tiap bulan</Istilah>   → teks bergaris titik-titik, klik untuk penjelasan
//   <Istilah kunci="otomatis" />                               → ikon "?" kecil di samping label
// Penjelasan diambil dari istilah.<kunci> di berkas terjemahan; dibuka dengan klik/Enter, ditutup dengan Esc/klik di luar.
export default function Istilah({ kunci, children }) {
  const { t } = useTranslation();
  const [buka, setBuka] = useState(false);
  const id = useId();
  const wadah = useRef(null);

  useEffect(() => {
    if (!buka) return undefined;
    const tutupLuar = (e) => {
      if (!wadah.current?.contains(e.target)) setBuka(false);
    };
    const tutupEsc = (e) => {
      if (e.key === "Escape") {
        e.stopPropagation();
        setBuka(false);
      }
    };
    document.addEventListener("pointerdown", tutupLuar);
    document.addEventListener("keydown", tutupEsc, true);
    return () => {
      document.removeEventListener("pointerdown", tutupLuar);
      document.removeEventListener("keydown", tutupEsc, true);
    };
  }, [buka]);

  const judul = t(`istilah.${kunci}.judul`);

  return (
    <span ref={wadah} className="relative inline-flex align-baseline">
      <button type="button" onClick={() => setBuka((b) => !b)} aria-expanded={buka} aria-controls={id}
        aria-label={children ? undefined : t("istilah.apaItu", { istilah: judul })}
        className={children
          ? "istilah rounded-sm text-inherit focus-visible:outline-2 focus-visible:outline-cyan"
          : "inline-flex h-5 w-5 items-center justify-center rounded-full text-redup transition-colors hover:text-utama focus-visible:outline-2 focus-visible:outline-cyan"}>
        {children ?? <LuCircleHelp aria-hidden="true" className="text-[1.05rem]" />}
      </button>
      {buka && (
        <span id={id} role="note"
          className="absolute left-1/2 top-full z-40 mt-2 w-72 -translate-x-1/2 rounded-xl border border-garis bg-kartu p-3.5 text-left text-sm font-normal normal-case tracking-normal text-tinta shadow-melayang animate-muncul">
          <span className="block font-semibold">{judul}</span>
          <span className="mt-1 block leading-relaxed text-redup">{t(`istilah.${kunci}.arti`)}</span>
        </span>
      )}
    </span>
  );
}
