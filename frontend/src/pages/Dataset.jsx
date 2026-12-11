import { useEffect, useState } from "react";
import { Link, useOutletContext } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { datasetAPI } from "../services/datasetAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import EmptyState from "../components/EmptyState";
import HeaderHalaman from "../components/HeaderHalaman";
import GenericTable from "../components/GenericTable";
import LoadingSpinner from "../components/LoadingSpinner";
import Pagination from "../components/Pagination";
import StatusBadge from "../components/StatusBadge";
import { formatAngka, formatPeriode, formatWaktu } from "../utils/format";

const STATUS = ["draft", "siap", "terbit", "dibatalkan", "ditarik"];

// Daftar dataset bulanan (SCR-09). Admin HR mengunggah & mengelola, Pimpinan hanya melihat.
export default function Dataset() {
  const { t, i18n } = useTranslation();
  const { user } = useOutletContext();
  const canEdit = user.role === "admin_hr"; // tampilan saja; backend tetap mengecek

  const [hasil, setHasil] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [query, setQuery] = useState({ status: "", periode_dari: "", periode_sampai: "", page: 1 });

  useEffect(() => {
    let aktif = true;
    datasetAPI
      .fetchAll(query)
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
  }, [query]);

  const terapkanQuery = (perubahan) => {
    setLoading(true);
    setQuery((q) => ({ ...q, page: 1, ...perubahan }));
  };

  const handleFilterChange = (evt) => {
    const { name, value } = evt.target;
    terapkanQuery({ [name]: value });
  };

  const tombolUnggah = canEdit && (
    <Link to="/dataset/unggah" className="btn btn-utama">
      {t("dataset.tombolUnggah")}
    </Link>
  );
  const adaFilter = query.status !== "" || query.periode_dari !== "" || query.periode_sampai !== "";
  const daftar = hasil?.data ?? [];
  const inputClass =
    "isian";
  const columns = ["judul", "periode", "status", "baris", "diunggah", "diterbitkan", "distribusi", "aksi"].map((k) => t(`dataset.kolom.${k}`));

  return (
    <div className="mx-auto w-full max-w-7xl">
      <HeaderHalaman judul={t("dataset.judul")} istilah="dataPegawai" penjelasan={t("dataset.penjelasan")}>
        {canEdit && (
          <>
            <Link to="/jenis-data" className="btn btn-sekunder">{t("dataset.tombolJenisData")}</Link>
            <Link to="/kolom" className="btn btn-sekunder">{t("dataset.tombolKelolaKolom")}</Link>
            {tombolUnggah}
          </>
        )}
      </HeaderHalaman>

      {error && <AlertBox type="error">{error}</AlertBox>}

      <div className="kartu overflow-hidden">
        <div className="bilah-filter">
          <select name="status" value={query.status} onChange={handleFilterChange}
            aria-label={t("dataset.filter.status")} className={inputClass}>
            <option value="">{t("dataset.filter.semuaStatus")}</option>
            {STATUS.map((s) => <option key={s} value={s}>{t(`status.${s}`)}</option>)}
          </select>
          <label className="flex items-center gap-2 text-sm text-teks">
            <span className="whitespace-nowrap">{t("dataset.filter.dari")}</span>
            <input type="month" name="periode_dari" value={query.periode_dari} onChange={handleFilterChange}
              aria-label={t("dataset.filter.periodeDari")} className={inputClass} />
          </label>
          <label className="flex items-center gap-2 text-sm text-teks">
            <span className="whitespace-nowrap">{t("dataset.filter.sampai")}</span>
            <input type="month" name="periode_sampai" value={query.periode_sampai} onChange={handleFilterChange}
              aria-label={t("dataset.filter.periodeSampai")} className={inputClass} />
          </label>
        </div>

        {loading && <LoadingSpinner text={t("dataset.memuat")} />}

        {!loading && daftar.length === 0 && (
          <EmptyState
            text={error ? t("dataset.gagalDimuat") : adaFilter ? t("dataset.tidakAdaYangCocok") : t("dataset.kosong")}
          />
        )}

        {!loading && daftar.length > 0 && (
          <>
            <GenericTable
              columns={columns}
              data={daftar}
              renderRow={(item) => (
                <>
                  <td className="px-4 py-3">
                    <p className="font-medium">{item.judul}</p>
                    <p className="text-xs text-redup">{item.nama_file_asli}</p>
                    {/* v5: file bisa berisi data apa saja — tampilkan jenis datanya */}
                    {item.jenis_data?.length > 0 && (
                      <ul className="mt-1 flex flex-wrap gap-1" aria-label={t("dataset.jenisData")}>
                        {item.jenis_data.slice(0, 3).map((n) => <li key={n} className="lencana bg-utama-muda text-utama">{n}</li>)}
                        {item.jenis_data.length > 3 && <li className="text-xs text-redup">+{item.jenis_data.length - 3}</li>}
                      </ul>
                    )}
                  </td>
                  <td className="px-4 py-3 whitespace-nowrap">{formatPeriode(item.periode, i18n.language)}</td>
                  <td className="px-4 py-3"><StatusBadge status={item.status} /></td>
                  <td className="px-4 py-3 text-right">{item.jumlah_baris == null ? "-" : formatAngka(item.jumlah_baris, i18n.language)}</td>
                  <td className="px-4 py-3">
                    <p>{item.diunggah_oleh?.name}</p>
                    <p className="whitespace-nowrap text-xs text-redup">{formatWaktu(item.created_at, i18n.language)}</p>
                  </td>
                  <td className="px-4 py-3 whitespace-nowrap text-redup">
                    {item.diterbitkan_pada ? formatWaktu(item.diterbitkan_pada, i18n.language) : "-"}
                  </td>
                  <td className="px-4 py-3 text-right">{item.jumlah_distribusi_aktif ?? 0}</td>
                  <td className="px-4 py-3">
                    <Link to={`/dataset/${item.id}`} className="btn-tautan text-utama">
                      {canEdit && ["draft", "siap"].includes(item.status) ? t("dataset.aksi.lanjutkan") : t("dataset.aksi.lihat")}
                    </Link>
                  </td>
                </>
              )}
            />
            <Pagination meta={hasil} onPageChange={(page) => { setLoading(true); setQuery((q) => ({ ...q, page })); }} disabled={loading} />
          </>
        )}
      </div>
    </div>
  );
}
