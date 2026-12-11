import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { katalogAPI } from "../services/katalogAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import EmptyState from "../components/EmptyState";
import HeaderHalaman from "../components/HeaderHalaman";
import { kelompokLembar } from "../utils/kategoriKolom";
import KlasifikasiBadge from "../components/KlasifikasiBadge";
import LoadingSpinner from "../components/LoadingSpinner";
import { formatPeriode, formatWaktu } from "../utils/format";

// Katalog Data Divisi (FR-150): apa yang boleh diterima divisi, arti setiap kolom, cakupan baris,
// kolom yang tersamar, dan kesegaran data. v4: kolom di luar kewenangan tidak ditampilkan — struktur
// data rahasia perusahaan; kebutuhan lain diajukan lewat permintaan dengan kata-kata sendiri.
export default function Katalog() {
  const { t, i18n } = useTranslation();
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const bahasa = i18n.language;

  useEffect(() => {
    let aktif = true;
    katalogAPI.fetch().then((d) => aktif && setData(d)).catch((err) => aktif && setError(getErrorMessage(err)));
    return () => {
      aktif = false;
    };
  }, []);

  if (error) return <AlertBox type="error">{error}</AlertBox>;
  if (!data) return <LoadingSpinner text={t("umum.memuat")} />;

  return (
    <div className="mx-auto w-full max-w-5xl space-y-6">
      <HeaderHalaman judul={t("katalog.judul")} istilah="kolom" penjelasan={t("katalog.penjelasan")}>
        <Link to="/permintaan-saya?baru=1" className="btn btn-utama">{t("katalog.ajukan")}</Link>
      </HeaderHalaman>

      {data.kesegaran && (
        <AlertBox type="info">
          {t("katalog.kesegaran", {
            periode: formatPeriode(data.kesegaran.periode, bahasa),
            waktu: formatWaktu(data.kesegaran.diterbitkan_pada, bahasa),
          })}
        </AlertBox>
      )}

      <section aria-labelledby="judul-kewenangan" className="space-y-3">
        <h3 id="judul-kewenangan" className="text-lg font-bold text-tinta">{t("katalog.kewenangan")}</h3>
        {data.akses.length === 0 && <div className="kartu"><EmptyState text={t("katalog.belumAda")} /></div>}
        {data.akses.map((a) => (
          <article key={a.id} className="kartu p-5 space-y-3">
            <div className="flex flex-wrap items-center gap-2">
              <span className="lencana bg-utama-muda text-utama">{t(`mode.${a.mode}`)}</span>
              {a.dataset && <span className="text-sm text-redup">{a.dataset.judul} · {formatPeriode(a.dataset.periode, bahasa)}</span>}
              {a.dari_permintaan && <span className="lencana bg-info-muda text-info">{t("katalog.dariPermintaan")}</span>}
              {a.distribusi_aktif && (
                <span className="text-xs text-redup">{t("dataSaya.berlakuSampai", { waktu: formatWaktu(a.distribusi_aktif.berlaku_sampai, bahasa) })}</span>
              )}
            </div>
            <p className="text-sm text-tinta">
              <span className="font-semibold">{t("katalog.cakupan")}: </span>
              {a.cakupan_baris ?? t("katalog.semuaBaris")}
            </p>
            <table className="w-full text-sm">
              <caption className="sr-only">{t("katalog.daftarKolom")}</caption>
              <thead>
                <tr className="border-b border-garis text-left text-xs text-redup">
                  <th scope="col" className="py-1 pr-2">{t("katalog.kolom")}</th>
                  <th scope="col" className="py-1 pr-2">{t("katalog.arti")}</th>
                  <th scope="col" className="py-1">{t("katalog.sensitivitas")}</th>
                </tr>
              </thead>
              {kelompokLembar(a.kolom).map((g) => (
              <tbody key={g.lembar ?? "-"}>
                {/* v3: kolom dikelompokkan per sheet di file unduhan */}
                {g.lembar && (
                  <tr><th scope="rowgroup" colSpan={3} className="pt-3 pb-1 text-left text-xs font-semibold text-tinta">{t("pernyataanModal.sheet", { nama: g.lembar })}</th></tr>
                )}
                {g.kolom.map((k) => (
                  <tr key={k.kode} className="border-b border-garis/60 align-top">
                    <td className="py-1.5 pr-2 font-medium">
                      {k.nama}
                      {k.samarkan && <span className="ml-1 lencana bg-netral-muda text-netral">{t("sesuaikan.tersamar")}</span>}
                    </td>
                    <td className="py-1.5 pr-2 text-redup">{k.keterangan ?? "—"}</td>
                    <td className="py-1.5"><KlasifikasiBadge klasifikasi={k.klasifikasi} /></td>
                  </tr>
                ))}
              </tbody>
              ))}
            </table>
          </article>
        ))}
      </section>

      <section className="kartu flex flex-wrap items-center justify-between gap-3 p-5">
        <div className="min-w-0 flex-1">
          <h3 className="font-bold text-tinta">{t("katalog.butuhLain")}</h3>
          <p className="text-sm text-redup">{t("katalog.butuhLainPenjelasan")}</p>
        </div>
        <Link to="/permintaan-saya?baru=1" className="btn btn-sekunder">{t("katalog.ajukan")}</Link>
      </section>
    </div>
  );
}
