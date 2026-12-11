import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { rekapAPI } from "../services/rekapAPI";
import { datasetAPI } from "../services/datasetAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import EmptyState from "../components/EmptyState";
import GenericTable from "../components/GenericTable";
import LoadingSpinner from "../components/LoadingSpinner";
import Pagination from "../components/Pagination";
import RingkasanRekap from "../components/RingkasanRekap";
import StatusBadge from "../components/StatusBadge";
import HeaderHalaman from "../components/HeaderHalaman";
import { formatPeriode, formatWaktu } from "../utils/format";

const TAB = ["divisi", "pengguna"];

// Rekap pemantauan (SCR-18, FR-090). Setiap baris membuka Riwayat Unduhan yang sudah terfilter.
export default function Rekap() {
  const { t, i18n } = useTranslation();
  const bahasa = i18n.language;

  const [ringkasan, setRingkasan] = useState(null);
  const [datasetList, setDatasetList] = useState([]);
  const [error, setError] = useState("");
  const [tab, setTab] = useState("divisi");
  const [queryDivisi, setQueryDivisi] = useState({ dataset_id: "", page: 1 });
  const [queryPengguna, setQueryPengguna] = useState({ dari: "", sampai: "", page: 1 });
  const [hasil, setHasil] = useState(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    Promise.all([rekapAPI.ringkasan(), datasetAPI.fetchAll({ status: "terbit", per_page: 100 })])
      .then(([data, dataset]) => {
        setRingkasan(data);
        setDatasetList(dataset.data);
      })
      .catch((err) => setError(getErrorMessage(err)));
  }, []);

  useEffect(() => {
    let aktif = true;
    const muat = tab === "divisi" ? rekapAPI.perDivisi(queryDivisi) : rekapAPI.perPengguna(queryPengguna);
    muat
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
  }, [tab, queryDivisi, queryPengguna]);

  const gantiTab = (baru) => {
    if (baru === tab) return;
    setLoading(true);
    setHasil(null);
    setTab(baru);
  };
  const ubahDivisi = (ubah) => {
    setLoading(true);
    setQueryDivisi((q) => ({ ...q, page: 1, ...ubah }));
  };
  const ubahPengguna = (ubah) => {
    setLoading(true);
    setQueryPengguna((q) => ({ ...q, page: 1, ...ubah }));
  };

  // Dataset yang sedang ditampilkan di tab Per Divisi (default terbit terbaru)
  const datasetId = queryDivisi.dataset_id || ringkasan?.dataset_terbaru?.id || "";
  const daftar = hasil?.data ?? [];
  const inputClass =
    "isian";
  const linkClass = "btn-tautan text-utama";

  if (ringkasan && !ringkasan.dataset_terbaru && datasetList.length === 0) {
    return (
      <div className="mx-auto w-full max-w-7xl">
        <HeaderHalaman judul={t("rekap.judul")} />
        <div className="kartu"><EmptyState text={t("rekap.kosong")} /></div>
      </div>
    );
  }

  return (
    <div className="mx-auto w-full max-w-7xl space-y-6">
      <HeaderHalaman judul={t("rekap.judul")} penjelasan={t("rekap.penjelasan")} />

      {error && <AlertBox type="error">{error}</AlertBox>}
      {ringkasan ? <RingkasanRekap ringkasan={ringkasan} /> : <LoadingSpinner text={t("rekap.memuat")} />}

      <div className="kartu overflow-hidden">
        <div role="tablist" aria-label={t("rekap.judul")} className="flex border-b border-garis">
          {TAB.map((k) => (
            <button key={k} type="button" role="tab" aria-selected={tab === k} onClick={() => gantiTab(k)}
              className={`px-5 py-3 text-sm ${tab === k ? "border-b-2 border-utama text-utama font-semibold" : "text-redup"}`}>
              {t(`rekap.tab.${k}`)}
            </button>
          ))}
        </div>

        <div className="bilah-filter">
          {tab === "divisi" ? (
            <label className="text-sm text-teks">
              {t("rekap.filter.dataset")}
              <select value={datasetId} onChange={(e) => ubahDivisi({ dataset_id: e.target.value })} className={inputClass}>
                {datasetList.map((d) => (
                  <option key={d.id} value={d.id}>{d.judul} ({formatPeriode(d.periode, bahasa)})</option>
                ))}
              </select>
            </label>
          ) : (
            <>
              <label className="text-sm text-teks">
                {t("rekap.filter.dari")}
                <input type="date" value={queryPengguna.dari} onChange={(e) => ubahPengguna({ dari: e.target.value })} className={inputClass} />
              </label>
              <label className="text-sm text-teks">
                {t("rekap.filter.sampai")}
                <input type="date" value={queryPengguna.sampai} onChange={(e) => ubahPengguna({ sampai: e.target.value })} className={inputClass} />
              </label>
              <p className="text-xs text-redup md:mt-6">{t("rekap.filter.bantuanTanggal")}</p>
            </>
          )}
        </div>

        {loading && <LoadingSpinner text={t("rekap.memuat")} />}
        {!loading && daftar.length === 0 && <EmptyState text={t(`rekap.kosongTab.${tab}`)} />}
        {!loading && daftar.length > 0 && tab === "divisi" && (
          <GenericTable
            columns={["divisi", "paket", "status", "berlakuSampai", "unduhan", "terakhir"].map((k) => t(`rekap.kolomDivisi.${k}`))}
            data={daftar}
            renderRow={(r) => (
              <>
                <td className="px-4 py-3">
                  <Link to={`/riwayat-unduhan?divisi_id=${r.divisi.id}&dataset_id=${datasetId}`} className={linkClass}>{r.divisi.nama}</Link>
                </td>
                <td className="px-4 py-3">{t("pemberian.paket.jumlah", { jumlah: r.paket_kolom.jumlah_kolom })}<p className="text-xs text-redup">{t(`mode.${r.mode}`)}</p></td>
                <td className="px-4 py-3"><StatusBadge status={r.status_efektif} /></td>
                <td className="px-4 py-3 whitespace-nowrap">{formatWaktu(r.berlaku_sampai, bahasa)}</td>
                <td className="px-4 py-3 text-right">{r.jumlah_unduhan}</td>
                <td className="px-4 py-3">
                  {r.pengunduh_terakhir ? (
                    <>
                      {r.pengunduh_terakhir.name}
                      <p className="text-xs text-redup">{formatWaktu(r.unduhan_terakhir_pada, bahasa)}</p>
                    </>
                  ) : (
                    <span className="text-peringatan">{t("rekap.belumMengunduh")}</span>
                  )}
                </td>
              </>
            )}
          />
        )}
        {!loading && daftar.length > 0 && tab === "pengguna" && (
          <GenericTable
            columns={["pengguna", "divisi", "unduhan", "dataset", "terakhir"].map((k) => t(`rekap.kolomPengguna.${k}`))}
            data={daftar}
            renderRow={(r) => (
              <>
                <td className="px-4 py-3">
                  <Link to={`/riwayat-unduhan?user_id=${r.user.id}`} className={linkClass}>{r.user.name}</Link>
                  <p className="text-xs text-redup">{r.user.email}</p>
                </td>
                <td className="px-4 py-3">{r.divisi?.nama ?? "—"}</td>
                <td className="px-4 py-3 text-right">{r.jumlah_unduhan}</td>
                <td className="px-4 py-3 text-right">{r.jumlah_dataset}</td>
                <td className="px-4 py-3 whitespace-nowrap">{formatWaktu(r.unduhan_terakhir_pada, bahasa)}</td>
              </>
            )}
          />
        )}
        {!loading && daftar.length > 0 && (
          <Pagination meta={hasil} disabled={loading}
            onPageChange={(page) => (tab === "divisi" ? setQueryDivisi : setQueryPengguna)((q) => { setLoading(true); return { ...q, page }; })} />
        )}
      </div>
    </div>
  );
}
