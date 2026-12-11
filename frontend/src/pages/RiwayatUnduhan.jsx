import { useEffect, useState } from "react";
import { Link, useOutletContext, useSearchParams } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { unduhanAPI } from "../services/unduhanAPI";
import { divisiAPI } from "../services/divisiAPI";
import { datasetAPI } from "../services/datasetAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import EmptyState from "../components/EmptyState";
import GenericTable from "../components/GenericTable";
import LoadingSpinner from "../components/LoadingSpinner";
import Modal from "../components/Modal";
import Pagination from "../components/Pagination";
import HeaderHalaman from "../components/HeaderHalaman";
import { formatAngka, formatPeriode, formatWaktu } from "../utils/format";

// Riwayat unduhan = bukti pernyataan (SCR-16). PIC melihat divisinya (dibatasi server);
// Admin HR & Pimpinan melihat semua dan bisa memfilter divisi & dataset.
export default function RiwayatUnduhan() {
  const { t, i18n } = useTranslation();
  const { user } = useOutletContext();
  const lihatSemua = user.role !== "pic_divisi";
  // Filter awal dari tautan (mis. dari halaman Rekap): ?divisi_id=…&dataset_id=…&user_id=…
  const [searchParams] = useSearchParams();

  const [hasil, setHasil] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [query, setQuery] = useState(() => ({
    dari: searchParams.get("dari") ?? "",
    sampai: searchParams.get("sampai") ?? "",
    divisi_id: searchParams.get("divisi_id") ?? "",
    dataset_id: searchParams.get("dataset_id") ?? "",
    user_id: searchParams.get("user_id") ?? "",
    page: 1,
  }));
  const [divisiList, setDivisiList] = useState([]);
  const [datasetList, setDatasetList] = useState([]);
  const [detail, setDetail] = useState(null);

  useEffect(() => {
    let aktif = true;
    unduhanAPI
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

  // Pilihan filter divisi & dataset hanya untuk Admin HR & Pimpinan
  useEffect(() => {
    if (!lihatSemua) return;
    Promise.all([divisiAPI.fetchAll(), datasetAPI.fetchAll({ per_page: 100 })])
      .then(([divisi, dataset]) => {
        setDivisiList(divisi);
        setDatasetList(dataset.data);
      })
      .catch((err) => setError(getErrorMessage(err)));
  }, [lihatSemua]);

  const handleFilterChange = (evt) => {
    const { name, value } = evt.target;
    setLoading(true);
    setQuery((q) => ({ ...q, page: 1, [name]: value }));
  };

  const bukaDetail = async (id) => {
    try {
      setDetail(await unduhanAPI.fetchById(id));
    } catch (err) {
      setError(getErrorMessage(err));
    }
  };

  const bahasa = i18n.language;
  const daftar = hasil?.data ?? [];
  const inputClass =
    "isian";
  const columns = ["waktu", "pengguna", "divisi", "dataset", "kolom", "tujuan", "aksi"].map((k) => t(`riwayatUnduhan.kolom.${k}`));

  return (
    <div className="mx-auto w-full max-w-7xl">
      <HeaderHalaman judul={lihatSemua ? t("riwayatUnduhan.judul") : t("riwayatUnduhan.judulSaya")}
        penjelasan={lihatSemua ? t("riwayatUnduhan.penjelasanSemua") : t("riwayatUnduhan.penjelasanDivisi")}>
        {/* Pimpinan sudah punya tab Rekap di layout */}
        {user.role === "admin_hr" && <Link to="/rekap" className="btn btn-sekunder">{t("riwayatUnduhan.lihatRekap")}</Link>}
      </HeaderHalaman>

      {error && <AlertBox type="error">{error}</AlertBox>}

      <div className="kartu overflow-hidden">
        <div className={`p-4 grid grid-cols-1 gap-3 ${lihatSemua ? "md:grid-cols-4" : "md:grid-cols-2"}`}>
          <label className="text-sm text-teks">
            {t("riwayatUnduhan.filter.dari")}
            <input type="date" name="dari" value={query.dari} onChange={handleFilterChange} className={inputClass} />
          </label>
          <label className="text-sm text-teks">
            {t("riwayatUnduhan.filter.sampai")}
            <input type="date" name="sampai" value={query.sampai} onChange={handleFilterChange} className={inputClass} />
          </label>
          {lihatSemua && (
            <>
              <label className="text-sm text-teks">
                {t("riwayatUnduhan.filter.divisi")}
                <select name="divisi_id" value={query.divisi_id} onChange={handleFilterChange} className={inputClass}>
                  <option value="">{t("riwayatUnduhan.filter.semuaDivisi")}</option>
                  {divisiList.map((d) => <option key={d.id} value={d.id}>{d.nama}</option>)}
                </select>
              </label>
              <label className="text-sm text-teks">
                {t("riwayatUnduhan.filter.dataset")}
                <select name="dataset_id" value={query.dataset_id} onChange={handleFilterChange} className={inputClass}>
                  <option value="">{t("riwayatUnduhan.filter.semuaDataset")}</option>
                  {datasetList.map((d) => <option key={d.id} value={d.id}>{d.judul}</option>)}
                </select>
              </label>
            </>
          )}
        </div>

        {loading && <LoadingSpinner text={t("riwayatUnduhan.memuat")} />}
        {!loading && daftar.length === 0 && <EmptyState text={t("riwayatUnduhan.kosong")} />}
        {!loading && daftar.length > 0 && (
          <>
            <GenericTable
              columns={columns}
              data={daftar}
              renderRow={(item) => (
                <>
                  <td className="px-4 py-3 whitespace-nowrap">{formatWaktu(item.created_at, bahasa)}</td>
                  <td className="px-4 py-3">
                    <p>{item.user.name}</p>
                    <p className="text-xs text-redup">{item.user.email}</p>
                  </td>
                  <td className="px-4 py-3">{item.divisi_nama ?? "—"}</td>
                  <td className="px-4 py-3">
                    <p>{item.dataset.judul}</p>
                    <p className="text-xs text-redup">
                      {formatPeriode(item.dataset.periode, bahasa)}
                    </p>
                  </td>
                  <td className="px-4 py-3 text-right">{item.jumlah_kolom}</td>
                  <td className="px-4 py-3 max-w-xs">
                    <p className="line-clamp-2 text-teks">{item.tujuan_penggunaan}</p>
                    {/* v2: penanda isi file & anomali (FR-151, FR-154, FR-161) */}
                    <span className="mt-1 flex flex-wrap gap-1">
                      {item.difilter && <span className="lencana bg-info-muda text-info">{t("riwayatUnduhan.penanda.difilter")}</span>}
                      {item.kolom_disamarkan?.length > 0 && <span className="lencana bg-netral-muda text-netral">{t("riwayatUnduhan.penanda.tersamar")}</span>}
                      {item.terenkripsi && <span className="lencana bg-sukses-muda text-sukses">{t("riwayatUnduhan.penanda.terenkripsi")}</span>}
                      {item.anomali?.map((a) => <span key={a} className="lencana bg-peringatan-muda text-peringatan">{t(`anomali.jenis.${a}`)}</span>)}
                    </span>
                  </td>
                  <td className="px-4 py-3">
                    <button type="button" onClick={() => bukaDetail(item.id)} className="btn-tautan text-utama">
                      {t("riwayatUnduhan.aksi.detail")}
                    </button>
                  </td>
                </>
              )}
            />
            <Pagination meta={hasil} disabled={loading} onPageChange={(page) => { setLoading(true); setQuery((q) => ({ ...q, page })); }} />
          </>
        )}
      </div>

      {detail && (
        <Modal open title={t("riwayatUnduhan.detail.judul")} onClose={() => setDetail(null)}>
          <dl className="grid grid-cols-1 md:grid-cols-3 gap-x-4 gap-y-2 text-sm">
            <dt className="text-redup">{t("riwayatUnduhan.detail.waktu")}</dt>
            <dd className="md:col-span-2">{formatWaktu(detail.created_at, bahasa)}</dd>
            <dt className="text-redup">{t("riwayatUnduhan.detail.pengguna")}</dt>
            <dd className="md:col-span-2">{detail.user.name} ({detail.user.email}) · {detail.divisi_nama ?? "—"}</dd>
            <dt className="text-redup">{t("riwayatUnduhan.detail.tujuan")}</dt>
            <dd className="md:col-span-2">{detail.tujuan_penggunaan}</dd>
            <dt className="text-redup">{t("riwayatUnduhan.detail.file")}</dt>
            <dd className="md:col-span-2 break-all">{detail.nama_file}<br /><span className="font-mono text-xs">SHA-256 {detail.hash_file}</span></dd>
            <dt className="text-redup">{t("riwayatUnduhan.detail.perangkat")}</dt>
            <dd className="md:col-span-2 break-all">{detail.ip_address} · {detail.user_agent ?? "-"}</dd>
          </dl>
          <h4 className="font-semibold text-teks mt-4">
            {t("riwayatUnduhan.detail.pernyataan", { versi: detail.pernyataan_versi, bahasa: detail.bahasa.toUpperCase() })}
          </h4>
          <p className="mt-1 p-3 bg-latar rounded-lg text-sm text-teks whitespace-pre-line">{detail.pernyataan_teks}</p>
          <h4 className="font-semibold text-teks mt-4">
            {t("riwayatUnduhan.detail.kolom", { jumlah: detail.kolom_diunduh.length, baris: formatAngka(detail.jumlah_baris, bahasa) })}
          </h4>
          <p className="mt-1 text-sm text-teks">{detail.kolom_diunduh.map((k) => k.nama).join(", ")}</p>
        </Modal>
      )}
    </div>
  );
}
