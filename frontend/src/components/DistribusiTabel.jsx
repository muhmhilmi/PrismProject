import { useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { pemberianAksesAPI } from "../services/pemberianAksesAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "./AlertBox";
import EmptyState from "./EmptyState";
import GenericTable from "./GenericTable";
import LoadingSpinner from "./LoadingSpinner";
import Pagination from "./Pagination";
import StatusBadge from "./StatusBadge";
import { formatPeriode, formatWaktu } from "../utils/format";

// Daftar hak unduh divisi (API-053). filter: { dataset_id, divisi_id, status_efektif }.
// tanpaDataset: sembunyikan kolom dataset (dipakai di halaman detail satu dataset).
export default function DistribusiTabel({ filter = {}, tanpaDataset = false }) {
  const { t, i18n } = useTranslation();
  const [hasil, setHasil] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [page, setPage] = useState(1);

  // Filter berubah → kembali ke halaman 1
  const kunciFilter = JSON.stringify(filter);
  const [filterSebelumnya, setFilterSebelumnya] = useState(kunciFilter);
  if (kunciFilter !== filterSebelumnya) {
    setFilterSebelumnya(kunciFilter);
    setPage(1);
    setLoading(true);
  }

  useEffect(() => {
    let aktif = true;
    pemberianAksesAPI
      .fetchDistribusi({ ...JSON.parse(kunciFilter), page })
      .then((data) => {
        if (aktif) {
          setHasil(data);
          setError("");
        }
      })
      .catch((err) => aktif && setError(getErrorMessage(err)))
      .finally(() => aktif && setLoading(false));
    return () => {
      aktif = false;
    };
  }, [kunciFilter, page]);

  const daftar = hasil?.data ?? [];
  const kunciKolom = ["dataset", "divisi", "paket", "mode", "tersedia", "berlaku", "status", "unduhan"].filter((k) => !(tanpaDataset && k === "dataset"));

  if (loading) return <LoadingSpinner text={t("distribusi.memuat")} />;

  return (
    <>
      {error && <AlertBox type="error">{error}</AlertBox>}
      {daftar.length === 0 && !error && <EmptyState text={t("distribusi.kosong")} />}
      {daftar.length > 0 && (
        <>
          <GenericTable
            columns={kunciKolom.map((k) => t(`distribusi.kolom.${k}`))}
            data={daftar}
            renderRow={(item) => (
              <>
                {!tanpaDataset && (
                  <td className="px-4 py-3">
                    <p className="font-medium">{item.dataset.judul}</p>
                    <p className="text-xs text-redup">{formatPeriode(item.dataset.periode, i18n.language)}</p>
                  </td>
                )}
                <td className="px-4 py-3">{item.divisi.nama}</td>
                <td className="px-4 py-3 whitespace-nowrap">{t("pemberian.paket.jumlah", { jumlah: item.paket_kolom.jumlah_kolom })}</td>
                <td className="px-4 py-3">{t(`mode.${item.mode}`)}</td>
                <td className="px-4 py-3 whitespace-nowrap">{formatWaktu(item.tersedia_pada, i18n.language)}</td>
                <td className="px-4 py-3 whitespace-nowrap">{formatWaktu(item.berlaku_sampai, i18n.language)}</td>
                <td className="px-4 py-3"><StatusBadge status={item.status_efektif} /></td>
                <td className="px-4 py-3 text-right">{item.jumlah_unduhan}</td>
              </>
            )}
          />
          <Pagination meta={hasil} onPageChange={(p) => { setLoading(true); setPage(p); }} />
        </>
      )}
    </>
  );
}
