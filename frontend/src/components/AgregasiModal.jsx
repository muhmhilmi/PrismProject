import { useEffect, useId, useState } from "react";
import { useTranslation } from "react-i18next";
import { dataSayaAPI } from "../services/dataSayaAPI";
import { getErrorDetail } from "../services/api";
import LoadingSpinner from "./LoadingSpinner";
import Modal from "./Modal";
import PesanError from "./PesanError";
import { formatAngka } from "../utils/format";

// Ringkasan jumlah pegawai per kelompok (FR-153) — tanpa data per orang dan tanpa pernyataan.
// Kelompok berisi kurang dari ambang ditampilkan "< ambang" agar individu tidak dapat dikenali.
export default function AgregasiModal({ distribusiId, onClose }) {
  const { t, i18n } = useTranslation();
  const idDimensi = useId();
  const [detail, setDetail] = useState(null);
  const [dimensi, setDimensi] = useState(["", ""]);
  const [hasil, setHasil] = useState(null);
  const [proses, setProses] = useState(false);
  const [error, setError] = useState(null);

  useEffect(() => {
    let aktif = true;
    dataSayaAPI.fetchById(distribusiId).then((d) => {
      if (!aktif) return;
      setDetail(d);
      const pertama = d.kolom.find((k) => k.dapat_disaring);
      setDimensi([pertama?.kode ?? "", ""]);
    }).catch((err) => aktif && setError(getErrorDetail(err)));
    return () => {
      aktif = false;
    };
  }, [distribusiId]);

  const hitung = async () => {
    try {
      setProses(true);
      setError(null);
      setHasil(await dataSayaAPI.agregasi(distribusiId, { dimensi: dimensi.filter(Boolean) }));
    } catch (err) {
      setError(getErrorDetail(err));
    } finally {
      setProses(false);
    }
  };

  const kolom = detail?.kolom.filter((k) => k.dapat_disaring) ?? [];
  const nama = (kode) => kolom.find((k) => k.kode === kode)?.nama ?? kode;

  return (
    <Modal open title={t("agregasi.judul")} onClose={onClose} busy={proses}
      footer={detail && kolom.length > 0 && (
        <button type="button" onClick={hitung} disabled={proses || !dimensi[0]} className="btn btn-utama">
          {proses ? t("umum.memproses") : t("agregasi.hitung")}
        </button>
      )}>
      {!detail && !error && <LoadingSpinner text={t("umum.memuat")} />}
      {error && <PesanError error={error} />}
      {detail && (
        <div className="space-y-4">
          <p className="text-sm text-redup">{t("agregasi.penjelasan", { ambang: detail.ambang_sel_kecil })}</p>
          {kolom.length === 0 ? (
            <p className="text-sm text-redup">{t("agregasi.tidakAdaKolom")}</p>
          ) : (
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              {[0, 1].map((i) => (
                <div key={i}>
                  <label htmlFor={`${idDimensi}-${i}`} className="block text-xs font-semibold text-tinta mb-1">
                    {i === 0 ? t("agregasi.kelompokkan") : t("agregasi.laluPer")}
                  </label>
                  <select id={`${idDimensi}-${i}`} value={dimensi[i]} className="isian pl-2.5 text-sm"
                    onChange={(e) => setDimensi((d) => d.map((x, j) => (j === i ? e.target.value : x)))}>
                    {i === 1 && <option value="">{t("agregasi.tanpa")}</option>}
                    {kolom.filter((k) => i === 0 || k.kode !== dimensi[0]).map((k) => <option key={k.kode} value={k.kode}>{k.nama}</option>)}
                  </select>
                </div>
              ))}
            </div>
          )}

          {hasil && (
            <table className="w-full text-sm">
              <caption className="text-left text-xs text-redup mb-1">{t("agregasi.total", { jumlah: formatAngka(hasil.total, i18n.language) })}</caption>
              <thead>
                <tr className="border-b border-garis text-left">
                  {hasil.dimensi.map((d) => <th key={d} scope="col" className="py-1 pr-2">{nama(d)}</th>)}
                  <th scope="col" className="py-1 text-right">{t("agregasi.jumlah")}</th>
                </tr>
              </thead>
              <tbody>
                {hasil.kelompok.map((k) => (
                  <tr key={k.nilai.join("|")} className="border-b border-garis/60">
                    {k.nilai.map((v, i) => <td key={i} className="py-1 pr-2">{v}</td>)}
                    <td className="py-1 text-right tabular-nums">
                      {k.jumlah === null ? <span title={t("agregasi.disembunyikan")}>{`< ${hasil.ambang}`}</span> : formatAngka(k.jumlah, i18n.language)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
      )}
    </Modal>
  );
}
