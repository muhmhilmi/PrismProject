import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { kolomAPI } from "../services/kolomAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import ConfirmDialog from "../components/ConfirmDialog";
import EmptyState from "../components/EmptyState";
import GenericTable from "../components/GenericTable";
import KlasifikasiBadge from "../components/KlasifikasiBadge";
import LoadingSpinner from "../components/LoadingSpinner";
import StatusBadge from "../components/StatusBadge";
import AliasModal from "../components/kolom/AliasModal";
import FormKolomModal from "../components/kolom/FormKolomModal";
import HeaderHalaman from "../components/HeaderHalaman";

// Alias selain nama resmi, untuk ringkasan di tabel
const aliasLain = (kolom) => kolom.alias.filter((a) => a.nama.trim().toLowerCase() !== kolom.nama.trim().toLowerCase());

export default function Kolom() {
  const { t } = useTranslation();

  const [kolom, setKolom] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  // ?perlu_ditinjau=1 dari pengingat di Beranda (FR-091)
  const [filter, setFilter] = useState(() => ({
    cari: "", klasifikasi: "", status: "", lembar: "",
    perluDitinjau: new URLSearchParams(window.location.search).get("perlu_ditinjau") === "1",
  }));

  // form: null = tertutup, { kolom: null } = tambah, { kolom } = ubah
  const [form, setForm] = useState(null);
  const [aliasKolomId, setAliasKolomId] = useState(null);
  const [statusTarget, setStatusTarget] = useState(null);
  const [statusBusy, setStatusBusy] = useState(false);
  const [muatUlang, setMuatUlang] = useState(0);

  // Seluruh kolom (≤ 300) dimuat sekali; cari & filter dilakukan di browser.
  // Setelah ada perubahan, muatUlangData() memicu pemuatan ulang tanpa spinner.
  useEffect(() => {
    let aktif = true;
    kolomAPI
      .fetchAll()
      .then((data) => {
        if (aktif) {
          setKolom(data);
          setError("");
        }
      })
      .catch((err) => aktif && setError(getErrorMessage(err)))
      .finally(() => aktif && setLoading(false));
    return () => {
      aktif = false;
    };
  }, [muatUlang]);

  const muatUlangData = () => setMuatUlang((n) => n + 1);

  const showSuccess = (message) => {
    setSuccess(message);
    setTimeout(() => setSuccess(""), 4000);
  };

  const handleFilterChange = (evt) => {
    const { name, value, type, checked } = evt.target;
    setFilter({ ...filter, [name]: type === "checkbox" ? checked : value });
  };

  const handleSaved = (message) => {
    setForm(null);
    showSuccess(message);
    muatUlangData();
  };

  const handleStatus = async () => {
    const target = statusTarget;
    try {
      setStatusBusy(true);
      setError("");
      await kolomAPI.setStatus(target.id, !target.is_active);
      showSuccess(t(target.is_active ? "kolom.berhasil.dinonaktifkan" : "kolom.berhasil.diaktifkan", { nama: target.nama }));
      muatUlangData();
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setStatusBusy(false);
      setStatusTarget(null);
    }
  };

  // Cari di nama resmi, kode, dan semua alias (nama header lama)
  const cari = filter.cari.trim().toLowerCase();
  const tampil = kolom.filter((item) => {
    const cocokCari =
      cari === "" ||
      item.nama.toLowerCase().includes(cari) ||
      item.kode.includes(cari) ||
      item.alias.some((alias) => alias.nama.toLowerCase().includes(cari));
    const cocokKlasifikasi = filter.klasifikasi === "" || item.klasifikasi === filter.klasifikasi;
    const cocokStatus = filter.status === "" || (filter.status === "aktif" ? item.is_active : !item.is_active);
    const cocokTinjau = !filter.perluDitinjau || !item.klasifikasi_ditinjau;
    const cocokLembar = filter.lembar === "" || String(item.lembar_id) === filter.lembar;
    return cocokCari && cocokKlasifikasi && cocokStatus && cocokTinjau && cocokLembar;
  });

  // v3: kolom dari banyak jenis data (sheet); filter & label hanya bila lebih dari satu
  const daftarLembar = [...new Map(kolom.filter((k) => k.lembar).map((k) => [k.lembar.id, k.lembar])).values()];
  const banyakLembar = daftarLembar.length > 1;

  const aliasKolom = kolom.find((item) => item.id === aliasKolomId) ?? null;
  const jumlahAktif = kolom.filter((item) => item.is_active).length;
  const inputClass =
    "isian";
  const columns = ["urutan", "nama", "klasifikasi", "tipe", "alias", "paket", "status", "aksi"].map((k) => t(`kolom.kolom.${k}`));

  return (
    <div className="mx-auto w-full max-w-7xl">
      <Link to="/dataset" className="text-sm btn-tautan text-utama">← {t("kolom.kembali")}</Link>
      <div className="mt-2">
        <HeaderHalaman judul={t("kolom.judul")} penjelasan={t("kolom.ringkasan", { total: kolom.length, aktif: jumlahAktif })}>
          <button type="button" onClick={() => setForm({ kolom: null })} className="btn btn-utama">
            {t("kolom.tombolTambah")}
          </button>
        </HeaderHalaman>
      </div>

      {error && <AlertBox type="error">{error}</AlertBox>}
      {success && <AlertBox type="success">{success}</AlertBox>}

      <div className="kartu overflow-hidden">
        <div className="bilah-filter">
          <input name="cari" value={filter.cari} onChange={handleFilterChange} placeholder={t("kolom.cariPlaceholder")}
            aria-label={t("kolom.cariLabel")} className={`${inputClass} md:col-span-2`} />
          <select name="klasifikasi" value={filter.klasifikasi} onChange={handleFilterChange}
            aria-label={t("kolom.filter.klasifikasiLabel")} className={inputClass}>
            <option value="">{t("kolom.filter.semuaKlasifikasi")}</option>
            {["umum", "pribadi", "sensitif"].map((k) => <option key={k} value={k}>{t(`klasifikasi.${k}`)}</option>)}
          </select>
          <select name="status" value={filter.status} onChange={handleFilterChange}
            aria-label={t("kolom.filter.statusLabel")} className={inputClass}>
            <option value="">{t("kolom.filter.semuaStatus")}</option>
            <option value="aktif">{t("status.aktif")}</option>
            <option value="nonaktif">{t("status.nonaktif")}</option>
          </select>
          {banyakLembar && (
            <select name="lembar" value={filter.lembar} onChange={handleFilterChange} aria-label={t("kolom.filter.lembarLabel")} className={inputClass}>
              <option value="">{t("kolom.filter.semuaLembar")}</option>
              {daftarLembar.map((l) => <option key={l.id} value={l.id}>{l.nama}</option>)}
            </select>
          )}
          <div className="flex items-center justify-between gap-3">
            <label className="flex items-center gap-2 text-sm text-teks">
              <input type="checkbox" name="perluDitinjau" checked={filter.perluDitinjau} onChange={handleFilterChange} />
              {t("kolom.filter.perluDitinjau")}
            </label>
            <p className="whitespace-nowrap text-xs text-redup" aria-live="polite">{t("kolom.jumlahHasil", { jumlah: tampil.length })}</p>
          </div>
        </div>

        {loading && <LoadingSpinner text={t("kolom.memuat")} />}

        {!loading && tampil.length === 0 && (
          <EmptyState text={error ? t("kolom.gagalDimuat") : t("kolom.kosong")} />
        )}

        {!loading && tampil.length > 0 && (
          <GenericTable
            columns={columns}
            data={tampil}
            gulir={{ label: t("kolom.daftar"), className: "max-h-[max(400px,calc(100vh-332px))]" }}
            renderRow={(item) => {
              const lain = aliasLain(item);
              return (
                <>
                  <td className="px-4 py-3 text-redup">{item.urutan}</td>
                  <td className="px-4 py-3">
                    <p className="font-medium">{item.nama}</p>
                    <p className="text-xs text-redup font-mono">{item.kode}</p>
                    <p className="text-xs text-redup">
                      {t(`kategoriKolom.${item.kategori}`)}
                      {banyakLembar && item.lembar && <> · {item.lembar.nama}</>}
                    </p>
                    {item.keterangan && <p className="text-xs text-redup mt-1">{item.keterangan}</p>}
                  </td>
                  <td className="px-4 py-3 space-y-1">
                    <KlasifikasiBadge klasifikasi={item.klasifikasi} />
                    {!item.klasifikasi_ditinjau && <p className="text-xs text-peringatan">{t("kolom.belumDitinjau")}</p>}
                  </td>
                  <td className="px-4 py-3">{t(`tipeData.${item.tipe_data}`)}</td>
                  <td className="px-4 py-3 text-xs text-redup">
                    {lain.length === 0 ? "-" : lain.slice(0, 2).map((a) => a.nama).join(", ")}
                    {lain.length > 2 && ` ${t("kolom.aliasLainnya", { jumlah: lain.length - 2 })}`}
                  </td>
                  <td className="px-4 py-3 text-center">{item.jumlah_paket}</td>
                  <td className="px-4 py-3">
                    <StatusBadge status={item.is_active ? "aktif" : "nonaktif"} />
                    {item.is_kunci && <p className="text-xs text-utama mt-1">{t("kolom.kolomKunci")}</p>}
                  </td>
                  <td className="px-4 py-3 whitespace-nowrap space-x-3">
                    <button type="button" onClick={() => setForm({ kolom: item })} className="btn-tautan text-utama">
                      {t("kolom.aksi.ubah")}
                    </button>
                    <button type="button" onClick={() => setAliasKolomId(item.id)} className="btn-tautan text-redup">
                      {t("kolom.aksi.alias")}
                    </button>
                    <button type="button" onClick={() => setStatusTarget(item)}
                      disabled={item.is_kunci && item.is_active}
                      title={item.is_kunci && item.is_active ? t("kolom.aksi.kunciTidakBisaNonaktif") : undefined}
                      className={`hover:underline disabled:text-redup disabled:no-underline ${
                        item.is_active ? "text-bahaya" : "text-sukses"
                      }`}>
                      {item.is_active ? t("kolom.aksi.nonaktifkan") : t("kolom.aksi.aktifkan")}
                    </button>
                  </td>
                </>
              );
            }}
          />
        )}
      </div>

      {form && <FormKolomModal kolom={form.kolom} onClose={() => setForm(null)} onSaved={handleSaved} />}

      {aliasKolom && <AliasModal kolom={aliasKolom} onClose={() => setAliasKolomId(null)} onChanged={muatUlangData} />}

      <ConfirmDialog
        open={statusTarget !== null}
        title={t(statusTarget?.is_active ? "kolom.konfirmasi.judulNonaktif" : "kolom.konfirmasi.judulAktif")}
        message={t(statusTarget?.is_active ? "kolom.konfirmasi.pesanNonaktif" : "kolom.konfirmasi.pesanAktif", {
          nama: statusTarget?.nama,
        })}
        confirmText={statusTarget?.is_active ? t("kolom.aksi.nonaktifkan") : t("kolom.aksi.aktifkan")}
        danger={statusTarget?.is_active}
        busy={statusBusy}
        onConfirm={handleStatus}
        onCancel={() => setStatusTarget(null)}
      />
    </div>
  );
}
