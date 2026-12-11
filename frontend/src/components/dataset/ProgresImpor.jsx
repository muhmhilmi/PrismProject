import { useTranslation } from "react-i18next";
import { LuLoaderCircle } from "react-icons/lu";
import { formatAngka } from "../../utils/format";

// Impor latar (v3): sheet yang sedang dibaca & jumlah baris. Angka dari server, diperbarui berkala.
export default function ProgresImpor({ impor }) {
  const { t, i18n } = useTranslation();
  const p = impor.progres ?? {};
  const persen = p.total_sheet ? Math.min(100, Math.round(((p.sheet_ke - 1) / p.total_sheet) * 100)) : null;

  return (
    <section aria-labelledby="judul-progres" className="kartu p-6 md:p-10">
      <div className="mx-auto max-w-xl text-center">
        <LuLoaderCircle aria-hidden="true" className="mx-auto mb-4 animate-spin text-5xl text-utama motion-reduce:animate-none" />
        <h2 id="judul-progres" className="text-2xl font-bold text-tinta">{t("progresImpor.judul")}</h2>
        <div aria-live="polite" className="mt-3 space-y-1 text-redup">
          {impor.status === "antre" || !p.sheet ? (
            <p>{t("progresImpor.antre")}</p>
          ) : (
            <>
              <p className="font-semibold text-tinta">{t("progresImpor.sheet", { ke: p.sheet_ke, total: p.total_sheet, nama: p.sheet })}</p>
              <p>{t("progresImpor.baris", { jumlah: formatAngka(p.baris ?? 0, i18n.language) })}</p>
            </>
          )}
        </div>
        <div role="progressbar" aria-label={t("progresImpor.judul")} aria-valuemin={0} aria-valuemax={100} aria-valuenow={persen ?? undefined}
          className="mt-5 h-2 overflow-hidden rounded-full bg-garis">
          {persen === null
            ? <div className="h-full w-1/3 animate-pulse rounded-full bg-utama/60" />
            : <div className="h-full rounded-full bg-utama transition-all duration-500" style={{ width: `${Math.max(persen, 4)}%` }} />}
        </div>
        <p className="mt-4 text-sm text-redup">{t("progresImpor.penjelasan")}</p>
      </div>
    </section>
  );
}
