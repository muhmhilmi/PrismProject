import { useTranslation } from "react-i18next";
import { formatAngka } from "../../utils/format";

const DIIMPOR = ["dikenal", "lembar_baru", "alias"];

// Daftar sheet di file (v3) beserta jenis data & jumlah barisnya
export default function IsiFile({ lembar, sheetAktif, onPilih }) {
  const { t, i18n } = useTranslation();
  const angka = (n) => (n == null ? "—" : formatAngka(n, i18n.language));

  return (
    <section aria-labelledby="judul-isi-file" className="kartu overflow-hidden">
      <div className="p-6 pb-3">
        <h3 id="judul-isi-file" className="text-xl font-semibold text-tinta">{t("isiFile.judul")}</h3>
        <p className="text-sm text-redup">{t("isiFile.penjelasan")}</p>
      </div>
      <div role="region" aria-labelledby="judul-isi-file" tabIndex={0} className="max-h-[28rem] overflow-auto">
        <table className="min-w-full text-sm">
          <thead className="sticky top-0 bg-utama-muda text-left text-tinta">
            <tr>
              <th scope="col" className="px-4 py-2 font-semibold">{t("isiFile.kolomSheet")}</th>
              <th scope="col" className="px-4 py-2 font-semibold">{t("isiFile.kolomJenis")}</th>
              <th scope="col" className="px-4 py-2 text-right font-semibold">{t("isiFile.kolomBaris")}</th>
              <th scope="col" className="px-4 py-2 text-right font-semibold">{t("isiFile.kolomKolom")}</th>
            </tr>
          </thead>
          <tbody>
            {lembar.map((s) => {
              const diimpor = DIIMPOR.includes(s.status_pemetaan) && s.lembar;
              return (
                <tr key={s.posisi} className={`border-t border-garis ${s.posisi === sheetAktif ? "bg-latar" : ""}`}>
                  <td className="px-4 py-2.5">
                    {onPilih && diimpor ? (
                      <button type="button" onClick={() => onPilih(s.posisi)} aria-label={`${t("isiFile.pilihSheet")} ${s.nama_sheet}`}
                        aria-pressed={s.posisi === sheetAktif} className="btn-tautan text-left font-medium text-utama">{s.nama_sheet}</button>
                    ) : (
                      <span className="font-medium text-tinta">{s.nama_sheet}</span>
                    )}
                  </td>
                  <td className="px-4 py-2.5">
                    {diimpor ? (
                      <>
                        <span className="text-tinta">{s.lembar.nama}</span>
                        {s.status_pemetaan !== "dikenal" && <span className="ml-2 text-xs text-redup">{t(`isiFile.status.${s.status_pemetaan}`)}</span>}
                      </>
                    ) : (
                      <span className="text-redup">{t(`isiFile.status.${s.status_pemetaan}`)}</span>
                    )}
                  </td>
                  <td className="px-4 py-2.5 text-right tabular-nums">{diimpor ? angka(s.jumlah_baris) : "—"}</td>
                  <td className="px-4 py-2.5 text-right tabular-nums">{angka(s.jumlah_kolom)}</td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
    </section>
  );
}
