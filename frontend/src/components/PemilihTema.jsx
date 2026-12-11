import { useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { LuMonitor, LuMoon, LuSun } from "react-icons/lu";
import { PILIHAN_TEMA, simpanTema, temaTersimpan } from "../utils/tema";

const IKON = { terang: LuSun, gelap: LuMoon, sistem: LuMonitor };

// Tombol segmen Terang / Gelap / Sistem. Semua pemilih di halaman ikut berubah bersamaan.
export default function PemilihTema() {
  const { t } = useTranslation();
  const [pilihan, setPilihan] = useState(temaTersimpan);

  useEffect(() => {
    const sinkron = (e) => setPilihan(e.detail);
    window.addEventListener("prism:tema", sinkron);
    return () => window.removeEventListener("prism:tema", sinkron);
  }, []);

  return (
    <div role="group" aria-label={t("tema.label")} className="inline-flex rounded-xl border border-garis bg-kartu p-1">
      {PILIHAN_TEMA.map((tema) => {
        const Ikon = IKON[tema];
        const aktif = pilihan === tema;
        return (
          <button key={tema} type="button" aria-pressed={aktif} onClick={() => simpanTema(tema)} title={t(`tema.${tema}`)}
            className={`rounded-lg p-1.5 text-base transition-colors focus-visible:outline-2 focus-visible:outline-cyan ${
              aktif ? "bg-utama text-di-utama" : "text-redup hover:bg-utama-muda hover:text-tinta"
            }`}>
            <Ikon aria-hidden="true" />
            <span className="sr-only">{t(`tema.${tema}`)}</span>
          </button>
        );
      })}
    </div>
  );
}
