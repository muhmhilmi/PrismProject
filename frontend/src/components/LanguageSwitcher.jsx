import { useTranslation } from "react-i18next";
import { BAHASA, gantiBahasa } from "../i18n";

// Pemilih bahasa ID/EN (tombol segmen). Kode bahasa tampil, nama lengkap untuk pembaca layar.
export default function LanguageSwitcher() {
  const { t, i18n } = useTranslation();

  return (
    <div role="group" aria-label={t("bahasa.label")} className="inline-flex rounded-xl border border-garis bg-kartu p-1">
      {BAHASA.map((bahasa) => {
        const aktif = i18n.language === bahasa;
        return (
          <button key={bahasa} type="button" aria-pressed={aktif} onClick={() => gantiBahasa(bahasa)}
            className={`rounded-lg px-3 py-1 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-cyan ${
              aktif ? "bg-utama text-di-utama" : "text-tinta hover:bg-utama-muda"
            }`}>
            {bahasa.toUpperCase()}
            <span className="sr-only"> {t(`bahasa.${bahasa}`)}</span>
          </button>
        );
      })}
    </div>
  );
}
