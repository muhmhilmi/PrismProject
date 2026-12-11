import { useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { auditLogAPI } from "../services/auditLogAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import ChecklistPicker from "../components/ChecklistPicker";
import EmptyState from "../components/EmptyState";
import GenericTable from "../components/GenericTable";
import LoadingSpinner from "../components/LoadingSpinner";
import Modal from "../components/Modal";
import Pagination from "../components/Pagination";
import HeaderHalaman from "../components/HeaderHalaman";
import { formatWaktu } from "../utils/format";

// Ringkasan objek dari metadata: snapshot nama divisi/kolom/paket saat event (BR-006)
const keteranganObjek = (metadata) => metadata?.divisi ?? metadata?.divisi_nama ?? metadata?.nama ?? metadata?.kode ?? null;

// Penampil audit log (SCR-17, FR-080). Hanya baca: tidak ada ubah/hapus/ekspor (BR-060).
export default function AuditLog() {
  const { t, i18n } = useTranslation();

  const [hasil, setHasil] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [query, setQuery] = useState({ dari: "", sampai: "", action: [], user_id: "", object_type: "", page: 1 });
  const [pilihan, setPilihan] = useState({ action: [], object_type: [], user: [] });
  const [detail, setDetail] = useState(null);

  useEffect(() => {
    let aktif = true;
    auditLogAPI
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

  useEffect(() => {
    auditLogAPI.pilihan().then(setPilihan).catch((err) => setError(getErrorMessage(err)));
  }, []);

  const ubahFilter = (nama, nilai) => {
    setLoading(true);
    setQuery((q) => ({ ...q, page: 1, [nama]: nilai }));
  };

  const labelAksi = (aksi) => t(`audit.aksi.${aksi}`, { defaultValue: aksi });
  const labelObjek = (tipe) => t(`audit.objek.${tipe}`, { defaultValue: tipe });
  const aktor = (log) => {
    if (log.user) return log.user.name;
    if (log.metadata?.aktor === "system") return t("audit.sistem");
    return log.metadata?.email ?? "—";
  };

  const bahasa = i18n.language;
  const daftar = hasil?.data ?? [];
  const inputClass =
    "isian";
  const columns = ["waktu", "pengguna", "aksi", "objek", "ip"].map((k) => t(`audit.kolom.${k}`));

  return (
    <div className="mx-auto w-full max-w-7xl">
      <HeaderHalaman judul={t("audit.judul")} istilah="jejak" penjelasan={t("audit.penjelasan")} />

      {error && <AlertBox type="error">{error}</AlertBox>}

      <div className="kartu overflow-hidden">
        <div className="bilah-filter">
          <label className="text-sm text-teks">
            {t("audit.filter.dari")}
            <input type="date" value={query.dari} onChange={(e) => ubahFilter("dari", e.target.value)} className={inputClass} />
          </label>
          <label className="text-sm text-teks">
            {t("audit.filter.sampai")}
            <input type="date" value={query.sampai} onChange={(e) => ubahFilter("sampai", e.target.value)} className={inputClass} />
          </label>
          <details className="text-sm text-teks relative">
            <summary className="isian cursor-pointer mt-5">
              {query.action.length === 0 ? t("audit.filter.semuaAksi") : t("audit.filter.aksiDipilih", { jumlah: query.action.length })}
            </summary>
            <div className="absolute z-10 mt-1 w-80 bg-kartu border border-garis rounded-lg shadow-lg p-3">
              <ChecklistPicker
                items={pilihan.action.map((a) => ({ id: a, label: labelAksi(a), hint: a }))}
                selected={query.action}
                onChange={(ids) => ubahFilter("action", ids)}
                searchLabel={t("audit.filter.cariAksi")}
                searchPlaceholder={t("audit.filter.cariAksi")}
              />
            </div>
          </details>
          <label className="text-sm text-teks">
            {t("audit.filter.pengguna")}
            <select value={query.user_id} onChange={(e) => ubahFilter("user_id", e.target.value)} className={inputClass}>
              <option value="">{t("audit.filter.semuaPengguna")}</option>
              {pilihan.user.map((u) => <option key={u.id} value={u.id}>{u.name} ({u.email})</option>)}
            </select>
          </label>
          <label className="text-sm text-teks">
            {t("audit.filter.objek")}
            <select value={query.object_type} onChange={(e) => ubahFilter("object_type", e.target.value)} className={inputClass}>
              <option value="">{t("audit.filter.semuaObjek")}</option>
              {pilihan.object_type.map((o) => <option key={o} value={o}>{labelObjek(o)}</option>)}
            </select>
          </label>
        </div>
        <p className="px-4 -mt-2 pb-3 text-xs text-redup">{t("audit.filter.bantuanTanggal")}</p>

        {loading && <LoadingSpinner text={t("audit.memuat")} />}
        {!loading && daftar.length === 0 && <EmptyState text={t("audit.kosong")} />}
        {!loading && daftar.length > 0 && (
          <>
            <GenericTable
              columns={columns}
              data={daftar}
              renderRow={(log) => (
                <>
                  <td className="px-4 py-3 whitespace-nowrap">
                    <button type="button" onClick={() => setDetail(log)} className="btn-tautan text-utama">
                      {formatWaktu(log.created_at, bahasa)}
                    </button>
                  </td>
                  <td className="px-4 py-3">
                    <p>{aktor(log)}</p>
                    {log.user && <p className="text-xs text-redup">{log.user.email}</p>}
                  </td>
                  <td className="px-4 py-3">{labelAksi(log.action)}</td>
                  <td className="px-4 py-3">
                    {log.object_type ? labelObjek(log.object_type) : "—"}
                    {keteranganObjek(log.metadata) && <p className="text-xs text-redup">{keteranganObjek(log.metadata)}</p>}
                  </td>
                  <td className="px-4 py-3 font-mono text-xs">{log.ip_address ?? "—"}</td>
                </>
              )}
            />
            <Pagination meta={hasil} disabled={loading} onPageChange={(page) => { setLoading(true); setQuery((q) => ({ ...q, page })); }} />
          </>
        )}
      </div>

      {detail && (
        <Modal open title={labelAksi(detail.action)} onClose={() => setDetail(null)}>
          <dl className="grid grid-cols-1 md:grid-cols-3 gap-x-4 gap-y-2 text-sm">
            <dt className="text-redup">{t("audit.kolom.waktu")}</dt>
            <dd className="md:col-span-2">{formatWaktu(detail.created_at, bahasa)}</dd>
            <dt className="text-redup">{t("audit.kolom.pengguna")}</dt>
            <dd className="md:col-span-2">{aktor(detail)}{detail.user && ` (${detail.user.email})`}</dd>
            <dt className="text-redup">{t("audit.detail.kodeAksi")}</dt>
            <dd className="md:col-span-2 font-mono text-xs">{detail.action}</dd>
            <dt className="text-redup">{t("audit.kolom.objek")}</dt>
            <dd className="md:col-span-2 break-all">
              {detail.object_type ? `${labelObjek(detail.object_type)} · ${detail.object_id}` : "—"}
            </dd>
            <dt className="text-redup">{t("audit.kolom.ip")}</dt>
            <dd className="md:col-span-2 font-mono text-xs">{detail.ip_address ?? "—"}</dd>
          </dl>
          <h4 className="font-semibold text-teks mt-4">{t("audit.detail.metadata")}</h4>
          <pre className="mt-1 p-3 bg-latar rounded-lg text-xs text-teks overflow-x-auto" aria-label={t("audit.detail.metadata")}>
            {detail.metadata ? JSON.stringify(detail.metadata, null, 2) : t("audit.detail.tanpaMetadata")}
          </pre>
        </Modal>
      )}
    </div>
  );
}
