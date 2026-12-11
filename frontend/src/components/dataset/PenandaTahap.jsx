import { useTranslation } from "react-i18next";

const TAHAP = ["pilihBerkas", "validasiKolom", "selesai"];

// Penanda posisi pada alur unggah dataset. aktif: 1, 2, atau 3.
export default function PenandaTahap({ aktif }) {
  const { t } = useTranslation();

  return (
    <ol aria-label={t("tahapUnggah.label")} className="kartu grid grid-cols-1 md:grid-cols-3 gap-4 p-4 md:p-5">
      {TAHAP.map((kunci, i) => {
        const nomor = i + 1;
        const tercapai = nomor <= aktif;
        return (
          <li key={kunci} aria-current={nomor === aktif ? "step" : undefined} className="flex items-center gap-3">
            <span aria-hidden="true"
              className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-lg font-semibold ${tercapai ? "bg-cyan-terang/40 text-tinta ring-2 ring-cyan-terang/60" : "bg-netral-muda text-redup"}`}>
              {nomor}
            </span>
            <span>
              <span className="block text-xs font-semibold uppercase tracking-wide text-redup">{t("tahapUnggah.tahap", { nomor })}</span>
              <span className={`block font-semibold ${tercapai ? "text-tinta" : "text-redup"}`}>{t(`tahapUnggah.${kunci}`)}</span>
            </span>
          </li>
        );
      })}
    </ol>
  );
}
