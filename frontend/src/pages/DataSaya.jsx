import { useEffect, useState } from "react";
import { LuChartColumn, LuDownload, LuFileSpreadsheet } from "react-icons/lu";
import { useTranslation } from "react-i18next";
import { dataSayaAPI } from "../services/dataSayaAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import EmptyState from "../components/EmptyState";
import LoadingSpinner from "../components/LoadingSpinner";
import AgregasiModal from "../components/AgregasiModal";
import PernyataanModal from "../components/PernyataanModal";
import StatusBadge from "../components/StatusBadge";
import HeaderHalaman from "../components/HeaderHalaman";
import Istilah from "../components/Istilah";
import MasaBerlaku from "../components/MasaBerlaku";
import { formatPeriode, formatWaktu } from "../utils/format";

// Data yang dibagikan ke divisi PIC (SCR-14): yang masih bisa diunduh di atas,
// lalu riwayat 90 hari tanpa tombol unduh.
export default function DataSaya() {
  const { t, i18n } = useTranslation();

  const [daftar, setDaftar] = useState([]);
  const [loading, setLoading] = useState(true);
  const [errorMuat, setErrorMuat] = useState("");
  const [error, setError] = useState("");
  const [unduhId, setUnduhId] = useState(null);
  const [ringkasId, setRingkasId] = useState(null);
  const [muatUlang, setMuatUlang] = useState(0);

  useEffect(() => {
    let aktif = true;
    dataSayaAPI
      .fetchAll(true)
      .then((data) => {
        if (aktif) {
          setDaftar(data);
          setErrorMuat("");
        }
      })
      .catch((err) => aktif && setErrorMuat(getErrorMessage(err)))
      .finally(() => aktif && setLoading(false));
    return () => {
      aktif = false;
    };
  }, [muatUlang]);

  const muatUlangData = () => {
    setLoading(true);
    setMuatUlang((n) => n + 1);
  };

  // Dialog tetap terbuka menampilkan layar "File berhasil diunduh"; daftar dimuat ulang di belakangnya
  const selesai = () => {
    setError("");
    muatUlangData();
  };

  const tidakAktif = (pesan) => {
    setUnduhId(null);
    setError(pesan);
    muatUlangData();
  };

  const berlaku = daftar.filter((d) => d.status_efektif === "aktif");
  const riwayat = daftar.filter((d) => d.status_efektif !== "aktif");
  const bahasa = i18n.language;

  return (
    <div className="mx-auto w-full max-w-5xl space-y-6">
      <HeaderHalaman judul={t("dataSaya.judul")} penjelasan={t("dataSaya.penjelasan")} />
      <p className="-mt-3 flex flex-wrap items-center gap-x-2 text-sm text-redup">
        <Istilah kunci="masaBerlaku">{t("istilah.masaBerlaku.judul")}</Istilah>
        <span aria-hidden="true">·</span>
        <Istilah kunci="pernyataan">{t("istilah.pernyataan.judul")}</Istilah>
        <span aria-hidden="true">·</span>
        <Istilah kunci="samarkan">{t("istilah.samarkan.judul")}</Istilah>
      </p>

      {errorMuat && <AlertBox type="error">{errorMuat}</AlertBox>}
      {error && <AlertBox type="error">{error}</AlertBox>}

      {loading && daftar.length === 0 && <LoadingSpinner text={t("dataSaya.memuat")} />}

      {!loading && berlaku.length === 0 && (
        <div className="kartu">
          <EmptyState text={t("dataSaya.kosong")} action={<p className="text-sm text-redup">{t("beranda.pic.belumAdaIsi")}</p>} />
        </div>
      )}

      {berlaku.length > 0 && (
        <ul className="space-y-3" aria-label={t("dataSaya.bisaDiunduh")}>
          {berlaku.map((d) => (
            <li key={d.id} className="kartu flex flex-col gap-5 p-5 lg:flex-row lg:items-center">
              <span aria-hidden="true" className="hidden h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-utama-muda text-xl text-utama md:flex">
                <LuFileSpreadsheet />
              </span>
              <div className="min-w-0 flex-1">
                <p className="font-bold text-tinta">
                  {d.dataset.judul}
                  {/* BR-125: akses tambahan dari permintaan */}
                  {d.permintaan_nomor && <span className="ml-2 lencana bg-info-muda text-info">{t("dataSaya.dariPermintaan", { nomor: d.permintaan_nomor })}</span>}
                </p>
                <p className="text-sm text-redup">
                  {formatPeriode(d.dataset.periode, bahasa)} · {t("dataSaya.jumlahKolom", { jumlah: d.jumlah_kolom })}
                </p>
                <p className="mt-1 text-xs text-redup">
                  {t("dataSaya.tersedia", { waktu: formatWaktu(d.tersedia_pada, bahasa) })} ·{" "}
                  {t("dataSaya.jumlahUnduhan", { jumlah: d.jumlah_unduhan_divisi })}
                </p>
              </div>
              <MasaBerlaku mulai={d.tersedia_pada} sampai={d.berlaku_sampai} />
              <div className="flex flex-wrap gap-2">
                <button type="button" onClick={() => setRingkasId(d.id)} className="btn btn-sekunder"
                  title={t("agregasi.bantuan")}>
                  <LuChartColumn aria-hidden="true" />
                  {t("agregasi.tombol")}
                </button>
                <button type="button" onClick={() => setUnduhId(d.id)} className="btn btn-utama">
                  <LuDownload aria-hidden="true" />
                  {t("dataSaya.tombolUnduh")}
                </button>
              </div>
            </li>
          ))
          }
        </ul>
      )}

      {!loading && riwayat.length > 0 && (
        <section aria-labelledby="judul-riwayat-data">
          <h3 id="judul-riwayat-data" className="text-lg font-bold text-tinta mb-3">{t("dataSaya.riwayat")}</h3>
          <ul className="kartu divide-y divide-garis">
            {riwayat.map((d) => (
              <li key={d.id} className="p-4 flex items-center gap-4 text-sm">
                <div className="flex-1 min-w-0">
                  <p className="font-medium text-tinta">{d.dataset.judul}</p>
                  <p className="text-xs text-redup">
                    {formatPeriode(d.dataset.periode, bahasa)} ·{" "}
                    {t("dataSaya.berlakuSampai", { waktu: formatWaktu(d.berlaku_sampai, bahasa) })}
                  </p>
                </div>
                <StatusBadge status={d.status_efektif} />
              </li>
            ))}
          </ul>
        </section>
      )}

      {ringkasId && <AgregasiModal distribusiId={ringkasId} onClose={() => setRingkasId(null)} />}

      {unduhId && (
        <PernyataanModal distribusiId={unduhId} onClose={() => setUnduhId(null)} onSelesai={selesai} onTidakAktif={tidakAktif} />
      )}
    </div>
  );
}
