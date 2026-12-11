import { useEffect, useState } from "react";
import { useOutletContext } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { userAPI } from "../services/userAPI";
import { divisiAPI } from "../services/divisiAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import ConfirmDialog from "../components/ConfirmDialog";
import EmptyState from "../components/EmptyState";
import GenericTable from "../components/GenericTable";
import LoadingSpinner from "../components/LoadingSpinner";
import Pagination from "../components/Pagination";
import StatusBadge from "../components/StatusBadge";
import FormPenggunaModal from "../components/pengguna/FormPenggunaModal";
import ResetPasswordModal from "../components/pengguna/ResetPasswordModal";
import HeaderHalaman from "../components/HeaderHalaman";
import { formatWaktu } from "../utils/format";

const PERAN = ["admin_hr", "pic_divisi", "pimpinan"];

export default function Pengguna() {
  const { user } = useOutletContext();
  const { t, i18n } = useTranslation();

  const [hasil, setHasil] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const [divisiList, setDivisiList] = useState([]);

  // Kata kunci dikirim saat form cari disubmit; filter pilihan langsung diterapkan
  const [cari, setCari] = useState("");
  const [query, setQuery] = useState({ q: "", role: "", divisi_id: "", status: "", page: 1 });
  const [muatUlang, setMuatUlang] = useState(0);

  // form: null = tertutup, { user: null } = tambah, { user } = ubah
  const [form, setForm] = useState(null);
  const [resetTarget, setResetTarget] = useState(null);
  const [statusTarget, setStatusTarget] = useState(null);
  const [statusBusy, setStatusBusy] = useState(false);

  useEffect(() => {
    let aktif = true;
    userAPI
      .fetchAll(query)
      .then((data) => {
        if (aktif) {
          setHasil(data);
          setError("");
        }
      })
      .catch((err) => aktif && setError(getErrorMessage(err)))
      .finally(() => aktif && setLoading(false));
    // Respons lama diabaikan bila filter sudah berganti
    return () => {
      aktif = false;
    };
  }, [query, muatUlang]);

  useEffect(() => {
    divisiAPI
      .fetchAll()
      .then(setDivisiList)
      .catch((err) => setError(getErrorMessage(err)));
  }, []);

  const terapkanQuery = (perubahan) => {
    setLoading(true);
    setQuery((q) => ({ ...q, page: 1, ...perubahan }));
  };

  const handleFilterChange = (evt) => {
    const { name, value } = evt.target;
    terapkanQuery({ [name]: value });
  };

  const handleCari = (e) => {
    e.preventDefault();
    if (cari.trim() !== query.q) terapkanQuery({ q: cari.trim() });
  };

  const muatUlangData = () => {
    setLoading(true);
    setMuatUlang((n) => n + 1);
  };

  const showSuccess = (message) => {
    setSuccess(message);
    setTimeout(() => setSuccess(""), 4000);
  };

  const handleSaved = (message) => {
    setForm(null);
    setResetTarget(null);
    showSuccess(message);
    muatUlangData();
  };

  const handleStatus = async () => {
    const target = statusTarget;
    try {
      setStatusBusy(true);
      setError("");
      await userAPI.setStatus(target.id, !target.is_active);
      showSuccess(t(target.is_active ? "pengguna.berhasil.dinonaktifkan" : "pengguna.berhasil.diaktifkan", { nama: target.name }));
      muatUlangData();
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setStatusBusy(false);
      setStatusTarget(null);
    }
  };

  const inputClass =
    "isian";
  const columns = ["nama", "peran", "divisi", "status", "loginTerakhir", "aksi"].map((kolom) => t(`pengguna.kolom.${kolom}`));
  const daftar = hasil?.data ?? [];
  const divisiAktif = divisiList.filter((divisi) => divisi.is_active);

  return (
    <div className="mx-auto w-full max-w-6xl">
      <HeaderHalaman judul={t("pengguna.judul")} penjelasan={hasil && t("pengguna.ringkasan", { total: hasil.total })}>
        <button type="button" onClick={() => setForm({ user: null })} className="btn btn-utama">
          {t("pengguna.tombolTambah")}
        </button>
      </HeaderHalaman>

      {error && <AlertBox type="error">{error}</AlertBox>}
      {success && <AlertBox type="success">{success}</AlertBox>}

      <div className="kartu overflow-hidden">
        <div className="bilah-filter">
          <form onSubmit={handleCari} className="md:col-span-2 flex gap-2">
            <input value={cari} onChange={(e) => setCari(e.target.value)} placeholder={t("pengguna.cariPlaceholder")}
              aria-label={t("pengguna.cariLabel")} className={inputClass} />
            <button type="submit" className="px-4 py-2 bg-utama-muda text-utama rounded-lg font-semibold">
              {t("pengguna.tombolCari")}
            </button>
          </form>
          <select name="role" value={query.role} onChange={handleFilterChange}
            aria-label={t("pengguna.filter.peranLabel")} className={inputClass}>
            <option value="">{t("pengguna.filter.semuaPeran")}</option>
            {PERAN.map((peran) => <option key={peran} value={peran}>{t(`peran.${peran}`)}</option>)}
          </select>
          <select name="divisi_id" value={query.divisi_id} onChange={handleFilterChange}
            aria-label={t("pengguna.filter.divisiLabel")} className={inputClass}>
            <option value="">{t("pengguna.filter.semuaDivisi")}</option>
            {divisiList.map((divisi) => <option key={divisi.id} value={divisi.id}>{divisi.nama}</option>)}
          </select>
          <select name="status" value={query.status} onChange={handleFilterChange}
            aria-label={t("pengguna.filter.statusLabel")} className={inputClass}>
            <option value="">{t("pengguna.filter.semuaStatus")}</option>
            <option value="aktif">{t("status.aktif")}</option>
            <option value="nonaktif">{t("status.nonaktif")}</option>
          </select>
        </div>

        {loading && <LoadingSpinner text={t("pengguna.memuat")} />}

        {!loading && daftar.length === 0 && (
          <EmptyState text={error ? t("pengguna.gagalDimuat") : t("pengguna.kosong")} />
        )}

        {!loading && daftar.length > 0 && (
          <GenericTable
            columns={columns}
            data={daftar}
            renderRow={(item) => {
              const diriSendiri = item.id === user.id;
              return (
                <>
                  <td className="px-4 py-3">
                    <p className="font-medium">
                      {item.name}
                      {diriSendiri && <span className="text-redup font-normal"> {t("pengguna.andaSendiri")}</span>}
                    </p>
                    <p className="text-xs text-redup">{item.email}</p>
                  </td>
                  <td className="px-4 py-3">{t(`peran.${item.role}`)}</td>
                  <td className="px-4 py-3">{item.divisi?.nama ?? "-"}</td>
                  <td className="px-4 py-3 space-y-1">
                    <StatusBadge status={item.is_active ? "aktif" : "nonaktif"} />
                    {item.must_change_password && (
                      <p className="text-xs text-peringatan">{t("pengguna.wajibGanti")}</p>
                    )}
                  </td>
                  <td className="px-4 py-3 whitespace-nowrap">
                    {item.last_login_at ? formatWaktu(item.last_login_at, i18n.language) : t("pengguna.belumPernahLogin")}
                  </td>
                  <td className="px-4 py-3 whitespace-nowrap space-x-3">
                    <button type="button" onClick={() => setForm({ user: item })} className="btn-tautan text-utama">
                      {t("pengguna.aksi.ubah")}
                    </button>
                    {!diriSendiri && (
                      <>
                        <button type="button" onClick={() => setResetTarget(item)} className="btn-tautan text-redup">
                          {t("pengguna.aksi.reset")}
                        </button>
                        <button type="button" onClick={() => setStatusTarget(item)}
                          className={item.is_active ? "btn-tautan text-bahaya" : "btn-tautan text-sukses"}>
                          {item.is_active ? t("pengguna.aksi.nonaktifkan") : t("pengguna.aksi.aktifkan")}
                        </button>
                      </>
                    )}
                  </td>
                </>
              );
            }}
          />
        )}

        <Pagination meta={hasil} disabled={loading} onPageChange={(page) => terapkanQuery({ page })} />
      </div>

      {form && (
        <FormPenggunaModal
          user={form.user}
          divisiAktif={divisiAktif}
          isDiriSendiri={form.user?.id === user.id}
          onClose={() => setForm(null)}
          onSaved={handleSaved}
        />
      )}

      {resetTarget && (
        <ResetPasswordModal user={resetTarget} onClose={() => setResetTarget(null)} onSaved={handleSaved} />
      )}

      <ConfirmDialog
        open={statusTarget !== null}
        title={t(statusTarget?.is_active ? "pengguna.konfirmasi.judulNonaktif" : "pengguna.konfirmasi.judulAktif")}
        message={t(statusTarget?.is_active ? "pengguna.konfirmasi.pesanNonaktif" : "pengguna.konfirmasi.pesanAktif", {
          nama: statusTarget?.name,
        })}
        confirmText={statusTarget?.is_active ? t("pengguna.aksi.nonaktifkan") : t("pengguna.aksi.aktifkan")}
        danger={statusTarget?.is_active}
        busy={statusBusy}
        onConfirm={handleStatus}
        onCancel={() => setStatusTarget(null)}
      />
    </div>
  );
}
