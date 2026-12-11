import { useEffect, useState } from "react";
import { Link, useLocation } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { permintaanAPI } from "../services/permintaanAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import EmptyState from "../components/EmptyState";
import HeaderHalaman from "../components/HeaderHalaman";
import LoadingSpinner from "../components/LoadingSpinner";
import Pagination from "../components/Pagination";
import StatusPermintaan from "../components/StatusPermintaan";
import { formatWaktu } from "../utils/format";

const STATUS = ["menunggu", "disetujui", "ditolak", "dibatalkan", ""];

// Kotak permintaan terpadu (UX-3, FR-125): akses baru, perpanjangan, perubahan cakupan, pencabutan
export default function KotakPermintaan() {
  const { t, i18n } = useTranslation();
  const [query, setQuery] = useState({ status: "menunggu", page: 1 });
  const [hasil, setHasil] = useState(null);
  const [error, setError] = useState("");
  const pesan = useLocation().state?.pesan;

  useEffect(() => {
    let aktif = true;
    permintaanAPI.fetchAll(query).then((d) => aktif && setHasil(d)).catch((err) => aktif && setError(getErrorMessage(err)));
    return () => {
      aktif = false;
    };
  }, [query]);

  return (
    <div className="mx-auto w-full max-w-6xl space-y-4">
      <HeaderHalaman judul={t("permintaan.judulKotak")} istilah="permintaan" penjelasan={t("permintaan.penjelasanKotak")} />

      <div role="tablist" aria-label={t("permintaan.saringStatus")} className="flex flex-wrap gap-2">
        {STATUS.map((s) => (
          <button key={s || "semua"} type="button" role="tab" aria-selected={query.status === s}
            onClick={() => setQuery({ status: s, page: 1 })}
            className={`btn btn-kecil ${query.status === s ? "btn-utama" : "btn-sekunder"}`}>
            {s ? t(`permintaan.status.${s}`) : t("permintaan.semua")}
          </button>
        ))}
      </div>

      {pesan && <AlertBox type="success">{pesan}</AlertBox>}
      {error && <AlertBox type="error">{error}</AlertBox>}
      {!hasil && !error && <LoadingSpinner text={t("umum.memuat")} />}
      {hasil && (
        <div className="kartu overflow-hidden">
          {hasil.data.length === 0 ? <EmptyState text={t("permintaan.kotakKosong")} /> : (
            <table className="w-full text-sm">
              <thead className="bg-permukaan text-left text-xs font-semibold text-redup">
                <tr>
                  <th scope="col" className="px-4 py-2">{t("permintaan.nomor")}</th>
                  <th scope="col" className="px-4 py-2">{t("permintaan.jenisLabel")}</th>
                  <th scope="col" className="px-4 py-2">{t("pemberian.form.divisi")}</th>
                  <th scope="col" className="px-4 py-2">{t("permintaan.kebutuhan")}</th>
                  <th scope="col" className="px-4 py-2">{t("permintaan.statusLabel")}</th>
                  <th scope="col" className="px-4 py-2">{t("permintaan.diajukan")}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-garis">
                {hasil.data.map((p) => (
                  <tr key={p.id} className="hover:bg-latar/60">
                    <td className="px-4 py-2"><Link to={`/permintaan/${p.id}`} className="font-bold text-utama btn-tautan">#{p.nomor}</Link></td>
                    <td className="px-4 py-2">{t(`permintaan.jenis.${p.jenis}`)}</td>
                    <td className="px-4 py-2">{p.divisi?.nama}<span className="block text-xs text-redup">{p.pemohon?.name}</span></td>
                    <td className="px-4 py-2 max-w-xs truncate" title={p.kebutuhan ?? p.tujuan}>{p.kebutuhan ?? p.tujuan}</td>
                    <td className="px-4 py-2"><StatusPermintaan status={p.status} /></td>
                    <td className="px-4 py-2 text-xs text-redup">{formatWaktu(p.created_at, i18n.language)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
          <Pagination meta={hasil} onPageChange={(page) => setQuery((q) => ({ ...q, page }))} />
        </div>
      )}
    </div>
  );
}
