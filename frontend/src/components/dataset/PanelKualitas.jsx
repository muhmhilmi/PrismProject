import { useState } from "react";
import { useTranslation } from "react-i18next";
import { LuShieldCheck } from "react-icons/lu";
import { datasetAPI } from "../../services/datasetAPI";
import { getErrorDetail } from "../../services/api";
import ConfirmDialog from "../ConfirmDialog";
import PesanError from "../PesanError";
import { formatAngka, formatPeriode, formatWaktu } from "../../utils/format";

const GAYA = {
  kritis: "bg-bahaya-muda text-bahaya",
  peringatan: "bg-peringatan-muda text-peringatan",
  info: "bg-info-muda text-info",
};

// Gerbang kualitas data sebelum terbit (FR-110, FR-111): perbandingan dengan dataset terbit
// sebelumnya dan pola data sensitif di kolom berklasifikasi rendah. Temuan kritis wajib
// dikonfirmasi (dengan alasan) sebelum tombol Terbitkan diterima server.
export default function PanelKualitas({ dataset, bolehKonfirmasi, onDiperbarui }) {
  const { t, i18n } = useTranslation();
  const [buka, setBuka] = useState(false);
  const [proses, setProses] = useState(false);
  const [error, setError] = useState(null);
  const kualitas = dataset.kualitas;
  if (!kualitas) return null;

  const bahasa = i18n.language;
  const angka = (n) => formatAngka(n, bahasa);
  const uraian = (temuan) => t(`kualitas.temuan.${temuan.kode}`, {
    ...temuan.nilai,
    kolom: temuan.nama_kolom,
    pola: temuan.nilai?.pola ? t(`kualitas.pola.${temuan.nilai.pola}`) : "",
    klasifikasi: temuan.nilai?.klasifikasi ? t(`klasifikasi.${temuan.nilai.klasifikasi}`) : "",
    jumlahTeks: temuan.nilai?.jumlah !== undefined ? angka(temuan.nilai.jumlah) : "",
  });

  const konfirmasi = async (alasan) => {
    try {
      setProses(true);
      setError(null);
      onDiperbarui(await datasetAPI.konfirmasiKualitas(dataset.id, alasan));
      setBuka(false);
    } catch (err) {
      setError(getErrorDetail(err));
      setBuka(false);
    } finally {
      setProses(false);
    }
  };

  const urutan = { kritis: 0, peringatan: 1, info: 2 };
  const temuan = [...kualitas.temuan].sort((a, b) => urutan[a.tingkat] - urutan[b.tingkat]);

  return (
    <section className="kartu p-6 space-y-3" aria-labelledby="judul-kualitas">
      <h3 id="judul-kualitas" className="text-xl font-semibold text-teks flex items-center gap-2">
        <LuShieldCheck aria-hidden="true" className="text-utama" />{t("kualitas.judul")}
      </h3>
      <p className="text-sm text-redup">
        {kualitas.pembanding
          ? t("kualitas.dibandingkan", { judul: kualitas.pembanding.judul, periode: formatPeriode(kualitas.pembanding.periode, bahasa) })
          : t("kualitas.tanpaPembanding")}
      </p>
      {error && <PesanError error={error} />}

      {temuan.length === 0 ? (
        <p className="text-sm text-sukses">{t("kualitas.bersih")}</p>
      ) : (
        <ul className="space-y-2">
          {temuan.map((x, i) => (
            <li key={`${x.kode}-${x.kolom ?? i}`} className="flex items-start gap-2 text-sm">
              <span className={`lencana shrink-0 ${GAYA[x.tingkat]}`}>{t(`kualitas.tingkat.${x.tingkat}`)}</span>
              <span>{uraian(x)}</span>
            </li>
          ))}
        </ul>
      )}

      {dataset.kualitas_dikonfirmasi_pada && (
        <p className="text-sm text-redup">
          {t("kualitas.sudahDikonfirmasi", { nama: dataset.kualitas_dikonfirmasi_oleh?.name ?? "", waktu: formatWaktu(dataset.kualitas_dikonfirmasi_pada, bahasa), alasan: dataset.alasan_konfirmasi_kualitas })}
        </p>
      )}
      {dataset.perlu_konfirmasi_kualitas && (
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-bahaya-muda p-3">
          <p className="text-sm text-bahaya">{t("kualitas.perluKonfirmasi")}</p>
          {bolehKonfirmasi && (
            <button type="button" onClick={() => setBuka(true)} disabled={proses} className="btn btn-sekunder">{t("kualitas.konfirmasi")}</button>
          )}
        </div>
      )}
      {dataset.pemisahan_tugas && dataset.status === "siap" && <p className="text-xs text-redup">{t("kualitas.pemisahanTugas")}</p>}

      <ConfirmDialog open={buka} title={t("kualitas.konfirmasiJudul")} message={t("kualitas.konfirmasiPesan")} confirmText={t("kualitas.konfirmasi")}
        requireReason busy={proses} onConfirm={konfirmasi} onCancel={() => setBuka(false)} />
    </section>
  );
}
