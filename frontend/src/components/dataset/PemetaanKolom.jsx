import { useTranslation } from "react-i18next";
import AlertBox from "../AlertBox";
import KlasifikasiBadge from "../KlasifikasiBadge";

// Tampilan baca pemetaan header file ke Master Kolom (SCR-11 bagian 2). Keputusan kolom
// dibuat di Tahap 2 (TahapValidasiKolom); halaman ini untuk dataset lama dan Pimpinan.
export default function PemetaanKolom({ dataset, subjudul = null }) {
  const { t } = useTranslation();

  const hasilPemetaan = (p) => (
    <>
      {p.master_kolom ? (
        <span className="flex flex-wrap items-center gap-2">
          <span className="text-tinta">{p.master_kolom.nama}</span>
          <KlasifikasiBadge klasifikasi={p.master_kolom.klasifikasi} />
        </span>
      ) : (
        <span className="text-redup">{t(`pemetaan.status.${p.status_pemetaan}`)}</span>
      )}
      {p.master_kolom && p.status_pemetaan !== "dikenal" && (
        <span className="block mt-1 text-xs text-redup">{t(`pemetaan.status.${p.status_pemetaan}`)}</span>
      )}
    </>
  );

  return (
    <section className="kartu p-6 space-y-4" aria-labelledby="judul-pemetaan">
      <h3 id="judul-pemetaan" className="text-xl font-semibold">
        {t("pemetaan.judul")}{subjudul && <span className="font-normal text-redup"> · {subjudul}</span>}
      </h3>

      {dataset.kolom_hilang.length > 0 && (
        <AlertBox type="warning">
          {t("pemetaan.hilang", { jumlah: dataset.kolom_hilang.length, kolom: dataset.kolom_hilang.map((k) => k.nama).join(", ") })}
        </AlertBox>
      )}

      {/* File bisa memuat ratusan kolom: tabel digulir di tempat */}
      <div role="region" aria-labelledby="judul-pemetaan" tabIndex={0} className="max-h-[40rem] overflow-y-auto rounded-isian border border-garis">
        <table className="min-w-full text-sm">
          <thead className="sticky top-0 z-10 bg-utama-muda text-left text-tinta">
            <tr>
              <th scope="col" className="w-1/3 px-4 py-2 font-semibold">{t("pemetaan.tabel.kolomExcel")}</th>
              <th scope="col" className="px-4 py-2 font-semibold">{t("pemetaan.tabel.dipetakanKe")}</th>
            </tr>
          </thead>
          <tbody>
            {dataset.pemetaan.map((p) => (
              <tr key={p.posisi} className="border-t border-garis align-top">
                <td className="px-4 py-3">
                  <span className="block font-medium text-tinta">{p.header_asli}</span>
                  <span className="block text-xs text-redup">{t("pemetaan.kolomKe", { posisi: p.posisi })}</span>
                </td>
                <td className="px-4 py-3">{hasilPemetaan(p)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </section>
  );
}
