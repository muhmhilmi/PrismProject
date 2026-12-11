import { useEffect, useState } from "react";
import { useOutletContext } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { divisiAPI } from "../services/divisiAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import EmptyState from "../components/EmptyState";
import GenericTable from "../components/GenericTable";
import LoadingSpinner from "../components/LoadingSpinner";
import Modal from "../components/Modal";
import StatusBadge from "../components/StatusBadge";
import HeaderHalaman from "../components/HeaderHalaman";
import FormDivisiModal from "../components/divisi/FormDivisiModal";
import { formatWaktu } from "../utils/format";

export default function Divisi() {
  const { user } = useOutletContext();
  const { t, i18n } = useTranslation();
  const canEdit = user.role === "admin_hr"; // tampilan saja; backend tetap mengecek

  const [divisi, setDivisi] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const [form, setForm] = useState(null); // { divisi: null } = tambah, { divisi } = ubah
  const [filter, setFilter] = useState({ cari: "", status: "" });
  const [riwayat, setRiwayat] = useState({ divisi: null, data: [], loading: false, error: "" });

  // Dipanggil saat halaman dibuka dan setelah data berubah. Tidak mengubah
  // state sebelum await, agar aman dipanggil dari useEffect.
  const loadDivisi = async () => {
    try {
      setDivisi(await divisiAPI.fetchAll());
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadDivisi();
  }, []);

  const showSuccess = (message) => {
    setSuccess(message);
    setTimeout(() => setSuccess(""), 3000);
  };

  const handleFilterChange = (evt) => {
    const { name, value } = evt.target;
    setFilter({ ...filter, [name]: value });
  };

  const handleSaved = (pesan) => {
    setForm(null);
    setError("");
    showSuccess(pesan);
    loadDivisi();
  };

  const handleToggle = async (item) => {
    const konfirmasi = item.is_active ? "divisi.konfirmasiNonaktifkan" : "divisi.konfirmasiAktifkan";
    if (!confirm(t(konfirmasi, { nama: item.nama }))) return;

    try {
      setError("");
      await divisiAPI.setStatus(item.id, !item.is_active);
      showSuccess(t(item.is_active ? "divisi.berhasilDinonaktifkan" : "divisi.berhasilDiaktifkan"));
      await loadDivisi();
    } catch (err) {
      setError(getErrorMessage(err));
    }
  };

  const handleRiwayat = async (item) => {
    setRiwayat({ divisi: item, data: [], loading: true, error: "" });
    // Abaikan respons lama bila user sudah membuka riwayat divisi lain
    const untukDivisiIni = (r) => r.divisi?.id === item.id;
    try {
      const data = await divisiAPI.fetchRiwayat(item.id);
      setRiwayat((r) => (untukDivisiIni(r) ? { ...r, data, loading: false } : r));
    } catch (err) {
      setRiwayat((r) => (untukDivisiIni(r) ? { ...r, loading: false, error: getErrorMessage(err) } : r));
    }
  };

  const tutupRiwayat = () => setRiwayat({ divisi: null, data: [], loading: false, error: "" });

  // Search & filter seperti Pertemuan 4
  const cari = filter.cari.toLowerCase();
  const filtered = divisi.filter((item) => {
    const cocokCari =
      item.nama.toLowerCase().includes(cari) || (item.kode || "").toLowerCase().includes(cari);
    const cocokStatus =
      filter.status === "" || (filter.status === "aktif" ? item.is_active : !item.is_active);
    return cocokCari && cocokStatus;
  });

  const jumlahAktif = divisi.filter((item) => item.is_active).length;
  const inputClass =
    "isian";

  const columns = ["no", "kode", "nama", "status", "aksi"].map((kolom) => t(`divisi.kolom.${kolom}`));

  return (
    <div className="mx-auto w-full max-w-5xl">
      <HeaderHalaman judul={t("divisi.judul")} penjelasan={t("divisi.ringkasan", { total: divisi.length, aktif: jumlahAktif })}>
        {canEdit && (
          <button type="button" onClick={() => setForm({ divisi: null })} className="btn btn-utama">{t("divisi.tombolTambah")}</button>
        )}
      </HeaderHalaman>

      {error && <AlertBox type="error">{error}</AlertBox>}

      {/* Melayang, karena tombol Ubah bisa berada jauh di bawah pada daftar 89 divisi */}
      {success && <div className="fixed right-6 top-20 z-40 w-80"><AlertBox type="success">{success}</AlertBox></div>}

      <div className="kartu overflow-hidden">
        <div className="bilah-filter">
          <input name="cari" value={filter.cari} onChange={handleFilterChange}
            placeholder={t("divisi.cariPlaceholder")} aria-label={t("divisi.cariLabel")} className={inputClass} />
          <select name="status" value={filter.status} onChange={handleFilterChange}
            aria-label={t("divisi.filterStatus")} className={`${inputClass} md:w-48`}>
            <option value="">{t("divisi.semuaStatus")}</option>
            <option value="aktif">{t("umum.aktif")}</option>
            <option value="nonaktif">{t("umum.nonaktif")}</option>
          </select>
          <p className="self-center whitespace-nowrap text-xs text-redup" aria-live="polite">{t("divisi.jumlahHasil", { jumlah: filtered.length })}</p>
        </div>

        {loading && <LoadingSpinner text={t("divisi.memuat")} />}

        {!loading && filtered.length === 0 && (
          <EmptyState text={error ? t("divisi.gagalDimuat") : t("divisi.tidakAdaYangCocok")} />
        )}

        {!loading && filtered.length > 0 && (
          <GenericTable
            columns={columns}
            data={filtered}
            gulir={{ label: t("divisi.daftar"), className: "max-h-[max(400px,calc(100vh-300px))]" }}
            renderRow={(item, index) => (
              <>
                <td className="px-4 py-3">{index + 1}</td>
                <td className="px-4 py-3">{item.kode || "-"}</td>
                <td className="px-4 py-3">{item.nama}</td>
                <td className="px-4 py-3">
                  <StatusBadge status={item.is_active ? "aktif" : "nonaktif"} />
                </td>
                <td className="px-4 py-3 whitespace-nowrap space-x-3">
                  <button onClick={() => handleRiwayat(item)} className="btn-tautan text-redup">
                    {t("divisi.aksiRiwayat")}
                  </button>
                  {canEdit && (
                    <>
                      <button onClick={() => setForm({ divisi: item })} className="btn-tautan text-utama">
                        {t("divisi.aksiUbah")}
                      </button>
                      <button onClick={() => handleToggle(item)}
                        className={item.is_active ? "btn-tautan text-bahaya" : "btn-tautan text-sukses"}>
                        {item.is_active ? t("divisi.aksiNonaktifkan") : t("divisi.aksiAktifkan")}
                      </button>
                    </>
                  )}
                </td>
              </>
            )}
          />
        )}
      </div>

      {form && <FormDivisiModal divisi={form.divisi} onClose={() => setForm(null)} onSaved={handleSaved} />}

      <Modal open={riwayat.divisi !== null} title={t("divisi.riwayat.judul")} onClose={tutupRiwayat}>
        <p className="text-sm text-redup mb-4">{riwayat.divisi?.nama}</p>

        {riwayat.loading && <LoadingSpinner text={t("divisi.riwayat.memuat")} />}
        {!riwayat.loading && riwayat.error && <AlertBox type="error">{riwayat.error}</AlertBox>}
        {!riwayat.loading && !riwayat.error && riwayat.data.length === 0 && (
          <EmptyState text={t("divisi.riwayat.kosong")} />
        )}
        {!riwayat.loading && riwayat.data.length > 0 && (
          <GenericTable
            columns={["berlakuMulai", "namaLama", "namaBaru", "diubahOleh"].map((kolom) => t(`divisi.riwayat.${kolom}`))}
            data={riwayat.data}
            renderRow={(item) => (
              <>
                <td className="px-4 py-3 whitespace-nowrap">{formatWaktu(item.berlaku_mulai, i18n.language)}</td>
                <td className="px-4 py-3">{item.nama_lama}</td>
                <td className="px-4 py-3">{item.nama_baru}</td>
                <td className="px-4 py-3">{item.pengubah?.name || "-"}</td>
              </>
            )}
          />
        )}
      </Modal>
    </div>
  );
}
