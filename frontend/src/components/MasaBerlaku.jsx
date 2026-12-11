import { LuClock } from "react-icons/lu";
import { useTranslation } from "react-i18next";
import { formatWaktu, sisaWaktu, teksSisa } from "../utils/format";

// Sisa waktu unduh sebagai teks + batang yang memendek, agar tenggat terbaca sekilas.
// Kurang dari 24 jam → warna peringatan (SCR-14).
export default function MasaBerlaku({ mulai, sampai, ringkas = false }) {
  const { t, i18n } = useTranslation();
  const sisa = sisaWaktu(sampai);
  const hampirHabis = sisa.hari === 0;
  const total = new Date(sampai) - new Date(mulai);
  const sisaMs = ((sisa.hari * 24 + sisa.jam) * 60 + sisa.menit) * 60000;
  const persen = total > 0 ? Math.max(4, Math.min(100, (sisaMs / total) * 100)) : 100;
  const warna = hampirHabis ? "bg-peringatan" : "bg-sukses";

  return (
    <div className={ringkas ? "" : "min-w-44"}>
      <span className={`lencana ${hampirHabis ? "bg-peringatan-muda text-peringatan" : "bg-sukses-muda text-sukses"}`}>
        <LuClock aria-hidden="true" />
        {teksSisa(t, sisa)}
      </span>
      {!ringkas && (
        <>
          <div aria-hidden="true" className="mt-2 h-1.5 overflow-hidden rounded-full bg-garis">
            <div className={`h-full rounded-full ${warna} transition-[width] duration-700`} style={{ width: `${persen}%` }} />
          </div>
          <p className="mt-1 text-xs text-redup">{t("dataSaya.berlakuSampai", { waktu: formatWaktu(sampai, i18n.language) })}</p>
        </>
      )}
    </div>
  );
}
