import { useEffect, useState } from "react";
import { Link, useLocation, useNavigate, useOutletContext, useSearchParams } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { pemberianAksesAPI } from "../services/pemberianAksesAPI";
import { divisiAPI } from "../services/divisiAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import ConfirmDialog from "../components/ConfirmDialog";
import DistribusiTabel from "../components/DistribusiTabel";
import EmptyState from "../components/EmptyState";
import GenericTable from "../components/GenericTable";
import LoadingSpinner from "../components/LoadingSpinner";
import PaketKolomModal from "../components/PaketKolomModal";
import Pagination from "../components/Pagination";
import StatusBadge from "../components/StatusBadge";
import TabHalaman from "../components/TabHalaman";
import HeaderHalaman from "../components/HeaderHalaman";
import { formatPeriode } from "../utils/format";

// Teks kolom Masa Berlaku: [baris utama, baris tambahan]
function masaBerlaku(item, t) {
  const distribusi = item.masa_berlaku;
  if (item.status === "dicabut") return ["-"];

  if (item.mode === "recurring") {
    const utama = t("pemberian.masa.sampaiDicabut");
    if (!distribusi) return [utama, t("pemberian.masa.belumAda")];
    if (distribusi.status === "aktif") return [utama, t("pemberian.masa.terbaruSisa", { jumlah: distribusi.sisa_hari })];
    return [utama, t(distribusi.status === "dicabut" ? "pemberian.masa.terbaruDitarik" : "pemberian.masa.terbaruKedaluwarsa")];
  }

  if (distribusi?.status === "aktif") return [t("pemberian.masa.sisa", { jumlah: distribusi.sisa_hari })];
  return [t(distribusi?.status === "dicabut" ? "pemberian.masa.ditarik" : "pemberian.masa.kedaluwarsa")];
}

// Akses divisi & distribusi (SCR-12). Admin HR mengelola; Pimpinan hanya melihat.
export default function PemberianAkses() {
  const { t, i18n } = useTranslation();
  const { user } = useOutletContext();
  const canEdit = user.role === "admin_hr"; // tampilan saja; backend tetap mengecek
  const location = useLocation();
  const navigate = useNavigate();

  // Tab ditentukan URL (?tab=distribusi). Admin HR memilihnya di halaman ini;
  // Pimpinan lewat tab bagian "Akses Divisi" di layout.
  const [searchParams] = useSearchParams();
  const tab = searchParams.get("tab") === "distribusi" ? "distribusi" : "pemberian";
  const [hasil, setHasil] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState(() => location.state?.pesan ?? "");
  const [query, setQuery] = useState({ divisi_id: "", mode: "", status: "aktif", page: 1 });
  const [filterDistribusi, setFilterDistribusi] = useState({ divisi_id: "", status_efektif: "" });
  const [divisiList, setDivisiList] = useState([]);
  const [paketTarget, setPaketTarget] = useState(null);
  const [cabutTarget, setCabutTarget] = useState(null);
  const [aktifTarget, setAktifTarget] = useState(null);
  const [aksiBusy, setAksiBusy] = useState(false);
  const [muatUlang, setMuatUlang] = useState(0);

  useEffect(() => {
    let aktif = true;
    pemberianAksesAPI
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
  }, [query, muatUlang]);

  // Pilihan filter
  useEffect(() => {
    divisiAPI
      .fetchAll()
      .then(setDivisiList)
      .catch((err) => setError(getErrorMessage(err)));
  }, []);

  // Pesan dari form cukup tampil sekali
  useEffect(() => {
    if (location.state?.pesan) navigate(location.pathname + location.search, { replace: true, state: null });
  }, [location, navigate]);

  useEffect(() => {
    if (!success) return undefined;
    const timer = setTimeout(() => setSuccess(""), 5000);
    return () => clearTimeout(timer);
  }, [success]);

  const handleFilterChange = (evt) => {
    const { name, value } = evt.target;
    setLoading(true);
    setQuery((q) => ({ ...q, page: 1, [name]: value }));
  };

  const handleCabut = async (alasan) => {
    const target = cabutTarget;
    try {
      setAksiBusy(true);
      setError("");
      const hasilCabut = await pemberianAksesAPI.cabut(target.id, alasan);
      setSuccess(t("pemberian.berhasil.dicabut", { divisi: target.divisi.nama, jumlah: hasilCabut.distribusi_dicabut }));
      setLoading(true);
      setMuatUlang((n) => n + 1);
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setAksiBusy(false);
      setCabutTarget(null);
    }
  };

  const handleAktifkan = async (alasan) => {
    const target = aktifTarget;
    try {
      setAksiBusy(true);
      setError("");
      await pemberianAksesAPI.aktifkanKembali(target.id, alasan);
      setSuccess(t("pemberian.berhasil.diaktifkan", { divisi: target.divisi.nama }));
      setLoading(true);
      setMuatUlang((n) => n + 1);
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setAksiBusy(false);
      setAktifTarget(null);
    }
  };

  const inputClass =
    "isian";
  const daftar = hasil?.data ?? [];
  const columns = ["divisi", "paket", "jenis", "masa", "status", "aksi"].map((k) => t(`pemberian.kolom.${k}`));

  return (
    <div className="mx-auto w-full max-w-7xl">
      <HeaderHalaman judul={t("pemberian.judul")} penjelasan={t("pemberian.penjelasan")}>
        {canEdit && <Link to="/pemberian-akses/baru" className="btn btn-utama">{t("pemberian.tombolBeri")}</Link>}
      </HeaderHalaman>

      {error && <AlertBox type="error">{error}</AlertBox>}
      {success && <AlertBox type="success">{success}</AlertBox>}

      {canEdit && (
        <TabHalaman label={t("pemberian.judul")} items={[
          { to: "/pemberian-akses", label: t("pemberian.tab.pemberian"), aktif: tab === "pemberian" },
          { to: "/pemberian-akses?tab=distribusi", label: t("pemberian.tab.distribusi"), aktif: tab === "distribusi" },
        ]} />
      )}

      <div className="kartu overflow-hidden">
        {tab === "pemberian" && (
          <>
            <div className="bilah-filter">
              <select name="divisi_id" value={query.divisi_id} onChange={handleFilterChange} aria-label={t("pemberian.filter.divisi")} className={inputClass}>
                <option value="">{t("pemberian.filter.semuaDivisi")}</option>
                {divisiList.map((d) => <option key={d.id} value={d.id}>{d.nama}</option>)}
              </select>
              <select name="mode" value={query.mode} onChange={handleFilterChange} aria-label={t("pemberian.filter.mode")} className={inputClass}>
                <option value="">{t("pemberian.filter.semuaMode")}</option>
                {["recurring", "sekali"].map((m) => <option key={m} value={m}>{t(`mode.${m}`)}</option>)}
              </select>
              <select name="status" value={query.status} onChange={handleFilterChange} aria-label={t("pemberian.filter.status")} className={inputClass}>
                <option value="">{t("pemberian.filter.semuaStatus")}</option>
                {["aktif", "dicabut", "selesai"].map((s) => <option key={s} value={s}>{t(`status.${s === "dicabut" ? "nonaktif" : s}`)}</option>)}
              </select>
            </div>

            {loading && <LoadingSpinner text={t("pemberian.memuat")} />}
            {!loading && daftar.length === 0 && <EmptyState text={t("pemberian.kosong")} />}
            {!loading && daftar.length > 0 && (
              <>
                <GenericTable
                  columns={columns}
                  data={daftar}
                  renderRow={(item) => (
                    <>
                      <td className="px-4 py-3">
                        <p className="font-medium">{item.divisi.nama}</p>
                        {!item.divisi.is_active && <p className="text-xs text-peringatan">{t("pemberian.divisiNonaktif")}</p>}
                      </td>
                      <td className="px-4 py-3">
                        <button type="button" onClick={() => setPaketTarget(item)} className="btn-tautan text-utama whitespace-nowrap"
                          aria-label={t("pemberian.paket.lihat", { jumlah: item.paket_kolom.jumlah_kolom, divisi: item.divisi.nama })}>
                          {t("pemberian.paket.jumlah", { jumlah: item.paket_kolom.jumlah_kolom })}
                        </button>
                      </td>
                      <td className="px-4 py-3">
                        <p className="whitespace-nowrap">{t(`mode.${item.mode}`)}</p>
                        {item.dataset && (
                          <p className="text-xs text-redup">{item.dataset.judul} ({formatPeriode(item.dataset.periode, i18n.language)})</p>
                        )}
                      </td>
                      <td className="px-4 py-3">
                        {masaBerlaku(item, t).map((teks, i) => (
                          <p key={teks} className={i === 0 ? "whitespace-nowrap" : "text-xs text-redup"}>{teks}</p>
                        ))}
                      </td>
                      <td className="px-4 py-3">
                        <StatusBadge status={item.status === "dicabut" ? "nonaktif" : item.status} />
                        {item.alasan_cabut && <p className="text-xs text-redup mt-1 max-w-xs">{item.alasan_cabut}</p>}
                      </td>
                      <td className="px-4 py-3">
                        {canEdit && item.status === "aktif" && (
                          <Link to={`/pemberian-akses/${item.id}/ubah`} className="btn-tautan text-utama mr-3"
                            aria-label={`${t("pemberian.aksi.ubah")} ${item.divisi.nama}`}>
                            {t("pemberian.aksi.ubah")}
                          </Link>
                        )}
                        {canEdit && item.status === "aktif" && (
                          <button type="button" onClick={() => setCabutTarget(item)} className="btn-tautan text-bahaya"
                            aria-label={`${t("pemberian.aksi.nonaktifkan")} ${item.divisi.nama}`}>
                            {t("pemberian.aksi.nonaktifkan")}
                          </button>
                        )}
                        {canEdit && item.bisa_diaktifkan && (
                          <button type="button" onClick={() => setAktifTarget(item)} className="btn-tautan text-utama"
                            aria-label={`${t("pemberian.aksi.aktifkanKembali")} ${item.divisi.nama}`}>
                            {t("pemberian.aksi.aktifkanKembali")}
                          </button>
                        )}
                      </td>
                    </>
                  )}
                />
                <Pagination meta={hasil} disabled={loading}
                  onPageChange={(page) => { setLoading(true); setQuery((q) => ({ ...q, page })); }} />
              </>
            )}
          </>
        )}

        {tab === "distribusi" && (
          <>
            <div className="bilah-filter">
              <select value={filterDistribusi.divisi_id} aria-label={t("pemberian.filter.divisi")} className={inputClass}
                onChange={(e) => setFilterDistribusi((f) => ({ ...f, divisi_id: e.target.value }))}>
                <option value="">{t("pemberian.filter.semuaDivisi")}</option>
                {divisiList.map((d) => <option key={d.id} value={d.id}>{d.nama}</option>)}
              </select>
              <select value={filterDistribusi.status_efektif} aria-label={t("pemberian.filter.status")} className={inputClass}
                onChange={(e) => setFilterDistribusi((f) => ({ ...f, status_efektif: e.target.value }))}>
                <option value="">{t("pemberian.filter.semuaStatus")}</option>
                {["aktif", "kedaluwarsa", "dicabut"].map((s) => <option key={s} value={s}>{t(`status.${s}`)}</option>)}
              </select>
            </div>
            <DistribusiTabel filter={filterDistribusi} />
          </>
        )}
      </div>

      <ConfirmDialog
        open={cabutTarget !== null}
        title={t("pemberian.konfirmasi.judul")}
        message={t("pemberian.konfirmasi.pesan", { divisi: cabutTarget?.divisi.nama })}
        confirmText={t("pemberian.aksi.nonaktifkan")}
        danger
        requireReason
        busy={aksiBusy}
        onConfirm={handleCabut}
        onCancel={() => setCabutTarget(null)}
      />

      <ConfirmDialog
        open={aktifTarget !== null}
        title={t("pemberian.konfirmasi.judulAktif")}
        message={t("pemberian.konfirmasi.pesanAktif", { divisi: aktifTarget?.divisi.nama })}
        confirmText={t("pemberian.aksi.aktifkanKembali")}
        requireReason
        busy={aksiBusy}
        onConfirm={handleAktifkan}
        onCancel={() => setAktifTarget(null)}
      />

      {paketTarget && <PaketKolomModal akses={paketTarget} onClose={() => setPaketTarget(null)} />}
    </div>
  );
}
