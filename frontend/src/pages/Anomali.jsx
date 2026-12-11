import { useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { rekapAPI } from "../services/rekapAPI";
import { auditLogAPI } from "../services/auditLogAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import EmptyState from "../components/EmptyState";
import HeaderHalaman from "../components/HeaderHalaman";
import LoadingSpinner from "../components/LoadingSpinner";
import Pagination from "../components/Pagination";
import { formatWaktu } from "../utils/format";

const JENIS = ["", "setelah_reset_password", "tujuan_berulang", "lonjakan_unduhan", "luar_jam_kerja"];

// Dashboard keamanan (FR-161, FR-160): unduhan bertanda anomali + keutuhan rantai audit.
// Penanda hanya untuk ditinjau; unduhan tetap sah dan tidak diblokir.
export default function Anomali() {
  const { t, i18n } = useTranslation();
  const [query, setQuery] = useState({ jenis: "", page: 1 });
  const [hasil, setHasil] = useState(null);
  const [integritas, setIntegritas] = useState(null);
  const [error, setError] = useState("");

  useEffect(() => {
    let aktif = true;
    rekapAPI.anomali(query).then((d) => aktif && setHasil(d)).catch((err) => aktif && setError(getErrorMessage(err)));
    return () => {
      aktif = false;
    };
  }, [query]);

  useEffect(() => {
    auditLogAPI.integritas().then(setIntegritas).catch(() => setIntegritas(null));
  }, []);

  return (
    <div className="mx-auto w-full max-w-6xl space-y-4">
      <HeaderHalaman judul={t("anomali.judul")} istilah="takBiasa" penjelasan={t("anomali.penjelasan")} />

      {integritas && (
        <AlertBox type={integritas.utuh ? "success" : "error"}>
          {integritas.utuh
            ? t("anomali.rantaiUtuh", { jumlah: integritas.baris_disegel })
            : t("anomali.rantaiRusak", { jumlah: integritas.jumlah_rusak })}
        </AlertBox>
      )}

      <div className="max-w-xs">
        <label htmlFor="saring-anomali" className="block text-xs font-semibold text-tinta mb-1">{t("anomali.saring")}</label>
        <select id="saring-anomali" value={query.jenis} onChange={(e) => setQuery({ jenis: e.target.value, page: 1 })} className="isian pl-2.5">
          {JENIS.map((j) => <option key={j || "semua"} value={j}>{j ? t(`anomali.jenis.${j}`) : t("permintaan.semua")}</option>)}
        </select>
      </div>

      {error && <AlertBox type="error">{error}</AlertBox>}
      {!hasil && !error && <LoadingSpinner text={t("umum.memuat")} />}
      {hasil && (
        <div className="kartu overflow-hidden">
          {hasil.data.length === 0 ? <EmptyState text={t("anomali.kosong")} /> : (
            <table className="w-full text-sm">
              <thead className="bg-permukaan text-left text-xs font-semibold text-redup">
                <tr>
                  <th scope="col" className="px-4 py-2">{t("anomali.waktu")}</th>
                  <th scope="col" className="px-4 py-2">{t("anomali.pengguna")}</th>
                  <th scope="col" className="px-4 py-2">{t("anomali.dataset")}</th>
                  <th scope="col" className="px-4 py-2">{t("anomali.penanda")}</th>
                  <th scope="col" className="px-4 py-2">{t("permintaan.tujuan")}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-garis">
                {hasil.data.map((u) => (
                  <tr key={u.id} className="align-top">
                    <td className="px-4 py-2 text-xs whitespace-nowrap">{formatWaktu(u.created_at, i18n.language)}</td>
                    <td className="px-4 py-2">{u.user.name}<span className="block text-xs text-redup">{u.divisi_nama}</span></td>
                    <td className="px-4 py-2">{u.dataset.judul}</td>
                    <td className="px-4 py-2">
                      <ul className="flex flex-wrap gap-1">
                        {u.anomali.map((a) => <li key={a} className="lencana bg-peringatan-muda text-peringatan">{t(`anomali.jenis.${a}`)}</li>)}
                      </ul>
                    </td>
                    <td className="px-4 py-2 text-xs text-redup max-w-xs">{u.tujuan_penggunaan}</td>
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
