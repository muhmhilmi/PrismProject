import { useEffect, useId, useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { pemberianAksesAPI } from "../services/pemberianAksesAPI";
import { kolomAPI } from "../services/kolomAPI";
import { divisiAPI } from "../services/divisiAPI";
import { datasetAPI } from "../services/datasetAPI";
import { getErrorDetail, getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import Istilah from "../components/Istilah";
import ChecklistFieldKategori from "../components/ChecklistFieldKategori";
import ConfirmDialog from "../components/ConfirmDialog";
import LoadingSpinner from "../components/LoadingSpinner";
import Modal from "../components/Modal";
import PesanError from "../components/PesanError";
import PilihDivisi from "../components/PilihDivisi";
import SamarkanPilihan from "../components/SamarkanPilihan";
import FilterBarisEditor from "../components/FilterBarisEditor";
import { filterLengkap } from "../utils/filterBaris";
import HeaderHalaman from "../components/HeaderHalaman";
import { formatPeriode } from "../utils/format";
import { WARNA_TITIK } from "../utils/kategoriKolom";

const KLASIFIKASI = ["umum", "pribadi", "sensitif"];
const MODE = ["recurring", "sekali"];

// Tambah akses (beberapa divisi sekaligus, masing-masing dapat salinan paket kolom) atau ubah
// paket kolom satu akses. Divisi dan jenis akses terkunci saat mengubah.
export default function PemberianAksesForm() {
  const { t, i18n } = useTranslation();
  const navigate = useNavigate();
  const { id } = useParams();
  const modeUbah = Boolean(id);
  const labelDivisiId = useId();

  const [kolomList, setKolomList] = useState([]);
  const [divisiList, setDivisiList] = useState([]);
  const [datasetList, setDatasetList] = useState([]);
  const [sumberSalin, setSumberSalin] = useState([]);
  const [akses, setAkses] = useState(null);
  const [loading, setLoading] = useState(true);
  const [gagalMuat, setGagalMuat] = useState("");
  const [dataForm, setDataForm] = useState({ mode: "recurring", dataset_id: "", divisi_ids: [], kolom_ids: [], catatan: "", samarkan_ids: [], filter_baris: null });
  // v2: jumlah baris yang lolos filter & dampak perubahan (FR-131, FR-162)
  const [jumlahFilter, setJumlahFilter] = useState(null);
  const [dampak, setDampak] = useState(null);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState(null);
  const [konfirmasi, setKonfirmasi] = useState(false);
  const [salinBuka, setSalinBuka] = useState(false);
  const [salinId, setSalinId] = useState("");
  const [salinBusy, setSalinBusy] = useState(false);

  useEffect(() => {
    let aktif = true;
    const muatAkses = modeUbah ? Promise.all([pemberianAksesAPI.fetchById(id), pemberianAksesAPI.fetchKolom(id)]) : Promise.resolve(null);
    const muatPilihan = modeUbah ? Promise.resolve(null) : Promise.all([divisiAPI.fetchAll(), datasetAPI.fetchAll({ status: "terbit", per_page: 100 })]);

    Promise.all([kolomAPI.fetchAll(), pemberianAksesAPI.fetchAll({ status: "aktif", per_page: 100 }), muatAkses, muatPilihan])
      .then(([kolom, aktifSemua, hasilAkses, pilihan]) => {
        if (!aktif) return;
        const isiPaket = hasilAkses ? hasilAkses[1].map((k) => k.id) : [];
        // Kolom nonaktif hanya tampil bila sudah ada di paket ini (BR-024)
        setKolomList(kolom.filter((k) => k.is_active || isiPaket.includes(k.id)));
        setSumberSalin(aktifSemua.data.filter((a) => a.id !== id));
        if (hasilAkses) {
          setAkses(hasilAkses[0]);
          setDataForm((f) => ({
            ...f, kolom_ids: isiPaket, catatan: hasilAkses[0].catatan ?? "",
            samarkan_ids: hasilAkses[1].filter((k) => k.samarkan).map((k) => k.id),
            filter_baris: hasilAkses[0].filter_baris ?? null,
          }));
        }
        if (pilihan) {
          setDivisiList(pilihan[0].filter((d) => d.is_active));
          setDatasetList(pilihan[1].data);
        }
      })
      .catch((err) => aktif && setGagalMuat(getErrorMessage(err)))
      .finally(() => aktif && setLoading(false));
    return () => {
      aktif = false;
    };
  }, [id, modeUbah]);

  const kunciFilter = JSON.stringify(filterLengkap(dataForm.filter_baris));
  useEffect(() => {
    if (loading) return undefined;
    let aktif = true;
    const jeda = setTimeout(() => {
      pemberianAksesAPI.pratinjauFilter(filterLengkap(dataForm.filter_baris), dataForm.mode === "sekali" ? dataForm.dataset_id || null : null)
        .then((d) => aktif && setJumlahFilter(d))
        .catch(() => aktif && setJumlahFilter(null));
    }, 400);
    return () => {
      aktif = false;
      clearTimeout(jeda);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [kunciFilter, loading, dataForm.dataset_id]);

  const dataV2 = () => ({
    samarkan_ids: dataForm.samarkan_ids.filter((x) => dataForm.kolom_ids.includes(x)),
    filter_baris: filterLengkap(dataForm.filter_baris),
  });

  const handleChange = (evt) => {
    const { name, value } = evt.target;
    setDataForm({ ...dataForm, [name]: value });
  };

  const simpanBaru = async () => {
    try {
      setSaving(true);
      setError(null);
      const hasil = await pemberianAksesAPI.create({
        kolom_ids: dataForm.kolom_ids,
        divisi_ids: dataForm.divisi_ids,
        mode: dataForm.mode,
        dataset_id: dataForm.mode === "sekali" ? dataForm.dataset_id : null,
        catatan: dataForm.catatan,
        ...dataV2(),
      });
      const jumlahDistribusi = hasil.dibuat.filter((d) => d.distribusi).length;
      navigate("/pemberian-akses", {
        state: { pesan: t("pemberian.berhasil.diberikan", { jumlah: hasil.dibuat.length, distribusi: jumlahDistribusi }) },
      });
    } catch (err) {
      const detail = getErrorDetail(err);
      // AKSES_SUDAH_ADA: sebutkan divisi yang bermasalah agar bisa dihapus dari pilihan
      const bermasalah = detail.data.divisi_bermasalah ?? [];
      setError({
        ...detail,
        rincian: [...detail.rincian, ...bermasalah.map((d) => t(`pemberian.form.bermasalah.${d.alasan}`, { divisi: d.nama }))],
      });
      setSaving(false);
    }
  };

  const simpanUbah = async () => {
    try {
      setSaving(true);
      setError(null);
      await pemberianAksesAPI.ubahKolom(id, { kolom_ids: dataForm.kolom_ids, catatan: dataForm.catatan, ...dataV2() });
      navigate("/pemberian-akses", { state: { pesan: t("pemberian.berhasil.diubah", { divisi: akses.divisi.nama }) } });
    } catch (err) {
      setError(getErrorDetail(err));
      setSaving(false);
      setKonfirmasi(false);
    }
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    if (!modeUbah) {
      simpanBaru();
      return;
    }
    // FR-162: tampilkan dampak sebelum perubahan disimpan
    try {
      setDampak(await pemberianAksesAPI.pratinjauUbah(id, { kolom_ids: dataForm.kolom_ids, ...dataV2() }));
    } catch {
      setDampak(null);
    }
    setKonfirmasi(true);
  };

  const handleSalin = async () => {
    try {
      setSalinBusy(true);
      setError(null);
      const isi = await pemberianAksesAPI.fetchKolom(salinId);
      const tersedia = new Set(kolomList.map((k) => k.id));
      setDataForm((f) => ({ ...f, kolom_ids: isi.filter((k) => k.is_active && tersedia.has(k.id)).map((k) => k.id) }));
      setSalinBuka(false);
      setSalinId("");
    } catch (err) {
      setError(getErrorDetail(err));
      setSalinBuka(false);
    } finally {
      setSalinBusy(false);
    }
  };

  if (loading) return <LoadingSpinner text={t("pemberian.form.memuat")} />;
  if (gagalMuat) return <AlertBox type="error">{gagalMuat}</AlertBox>;

  const adaKolomAktif = kolomList.some((k) => k.is_active && dataForm.kolom_ids.includes(k.id));
  const lengkap = adaKolomAktif && (modeUbah || (dataForm.divisi_ids.length > 0 && (dataForm.mode === "recurring" || dataForm.dataset_id)));
  const labelClass = "block text-sm font-semibold text-tinta mb-1";
  const judul = modeUbah ? t("pemberian.form.judulUbah") : t("pemberian.form.judul");

  return (
    <div className="mx-auto w-full max-w-5xl">
      <Link to="/pemberian-akses" className="text-sm btn-tautan text-utama">← {t("pemberian.form.kembali")}</Link>
      <div className="mt-2"><HeaderHalaman judul={judul} /></div>

      {error && <PesanError error={error} />}

      <form onSubmit={handleSubmit} className="kartu p-6 space-y-4">
        <p className="text-sm text-redup">{t("pemberian.form.penjelasan")}</p>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            {modeUbah ? (
              <>
                <label htmlFor="divisi-terkunci" className={labelClass}>{t("pemberian.form.divisi")}</label>
                <input id="divisi-terkunci" value={akses.divisi.nama} disabled className="isian" />
              </>
            ) : (
              <>
                <p id={labelDivisiId} className={labelClass}>{t("pemberian.form.divisi")}</p>
                <PilihDivisi labelId={labelDivisiId} disabled={saving} selected={dataForm.divisi_ids}
                  items={divisiList.map((d) => ({ id: d.id, label: d.nama, hint: d.kode ?? "" }))}
                  onChange={(ids) => setDataForm((f) => ({ ...f, divisi_ids: ids }))} />
              </>
            )}
          </div>
          <div>
            <span className="flex items-center gap-1.5">
              <label htmlFor="mode" className={labelClass}>{t("pemberian.form.mode")}</label>
              <Istilah kunci={dataForm.mode === "sekali" ? "sekali" : "otomatis"} />
            </span>
            <select id="mode" name="mode" value={modeUbah ? akses.mode : dataForm.mode} onChange={handleChange} disabled={saving || modeUbah} className="isian pl-2.5">
              {MODE.map((m) => <option key={m} value={m}>{t(`mode.${m}`)}</option>)}
            </select>
            <p className="text-xs text-redup mt-1">{t(`pemberian.form.info.${modeUbah ? akses.mode : dataForm.mode}`)}</p>
          </div>
        </div>

        {modeUbah && <p className="text-xs text-redup">{t("pemberian.form.terkunci")}</p>}

        {!modeUbah && dataForm.mode === "sekali" && (
          <div>
            <label htmlFor="dataset_id" className={labelClass}>{t("pemberian.form.dataset")}</label>
            <select id="dataset_id" name="dataset_id" value={dataForm.dataset_id} onChange={handleChange} required disabled={saving} className="isian">
              <option value="">{t("pemberian.form.pilihDataset")}</option>
              {datasetList.map((d) => (
                <option key={d.id} value={d.id}>{d.judul} ({formatPeriode(d.periode, i18n.language)})</option>
              ))}
            </select>
            {datasetList.length === 0 && <p className="text-xs text-peringatan mt-1">{t("pemberian.form.belumAdaTerbit")}</p>}
          </div>
        )}

        <div>
          {/* Legenda dan tombol salin sejajar dengan kolom Mode Akses, agar tidak tertutup panel divisi */}
          <div className="grid grid-cols-1 md:grid-cols-2 items-center gap-x-4 gap-y-2 mb-2">
            <p className="flex items-center gap-1.5 text-sm font-semibold text-tinta">{t("pemberian.form.pilihField")} <Istilah kunci="kolom" /></p>
            <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 md:flex-nowrap">
              <ul aria-label={t("pemberian.form.legendaLabel")} className="flex items-center gap-x-3">
                {KLASIFIKASI.map((k) => (
                  <li key={k} className="flex items-center gap-1.5 whitespace-nowrap text-xs font-medium text-tinta">
                    <span aria-hidden="true" className={`inline-block h-3 w-3 rounded-full ${WARNA_TITIK[k]}`} />
                    {t(`klasifikasi.${k}`)}
                  </li>
                ))}
              </ul>
              <button type="button" onClick={() => setSalinBuka(true)} disabled={saving || sumberSalin.length === 0} className="btn btn-sekunder whitespace-nowrap px-3 py-1.5 text-sm">
                {t("pemberian.form.salin.tombol")}
              </button>
            </div>
          </div>
          <ChecklistFieldKategori kolom={kolomList} selected={dataForm.kolom_ids} disabled={saving}
            onChange={(ids) => setDataForm((f) => ({ ...f, kolom_ids: ids }))} />
        </div>

        <SamarkanPilihan kolom={kolomList.filter((k) => dataForm.kolom_ids.includes(k.id))} selected={dataForm.samarkan_ids} disabled={saving}
          onChange={(ids) => setDataForm((f) => ({ ...f, samarkan_ids: ids }))} />

        <div className="space-y-2">
          <FilterBarisEditor filter={dataForm.filter_baris} disabled={saving}
            kolom={kolomList.filter((k) => k.is_active && k.dapat_difilter && (!k.lembar || k.lembar.is_utama)).map((k) => ({ kode: k.kode, nama: k.nama }))}
            muatNilai={(kode) => kolomAPI.nilai(kolomList.find((k) => k.kode === kode).id)}
            onChange={(f) => setDataForm((d) => ({ ...d, filter_baris: f }))} />
          {jumlahFilter?.dataset && (
            <p className="text-xs text-redup" aria-live="polite">
              {t("pemberian.form.jumlahBarisFilter", {
                jumlah: jumlahFilter.jumlah_baris, total: jumlahFilter.total_baris,
                dataset: `${jumlahFilter.dataset.judul} (${formatPeriode(jumlahFilter.dataset.periode, i18n.language)})`,
              })}
            </p>
          )}
        </div>

        <div>
          <label htmlFor="catatan" className={labelClass}>{t("pemberian.form.catatan")}</label>
          <textarea id="catatan" name="catatan" value={dataForm.catatan} onChange={handleChange} rows={2} maxLength={500}
            disabled={saving} placeholder={t("pemberian.form.catatanContoh")} className="isian" />
        </div>

        <div className="flex justify-end">
          <button type="submit" disabled={saving || !lengkap} className="btn btn-utama">
            {saving ? t("umum.menyimpan") : modeUbah ? t("pemberian.form.simpanUbah") : t("pemberian.form.simpan", { jumlah: dataForm.divisi_ids.length })}
          </button>
        </div>
      </form>

      {modeUbah && (
        <ConfirmDialog
          open={konfirmasi}
          title={t("pemberian.form.konfirmasi.judul")}
          message={(
            <>
              <span className="block">{t("pemberian.form.konfirmasi.pesan", { divisi: akses.divisi.nama })}</span>
              {dampak && (
                <span className="mt-2 block space-y-1 text-xs">
                  {dampak.kolom_ditambah.length > 0 && <span className="block">{t("dampak.ditambah", { kolom: dampak.kolom_ditambah.map((k) => k.nama).join(", ") })}</span>}
                  {dampak.kolom_dihapus.length > 0 && <span className="block">{t("dampak.dihapus", { kolom: dampak.kolom_dihapus.map((k) => k.nama).join(", ") })}</span>}
                  {dampak.sensitif_ditambah > 0 && <span className="block font-semibold text-bahaya">{t("dampak.sensitif", { jumlah: dampak.sensitif_ditambah })}</span>}
                  {dampak.samaran_dibuka.length > 0 && <span className="block font-semibold text-bahaya">{t("dampak.samaranDibuka", { kolom: dampak.samaran_dibuka.map((k) => k.nama).join(", ") })}</span>}
                  {dampak.jumlah_baris && dampak.filter_berubah && <span className="block">{t("dampak.baris", dampak.jumlah_baris)}</span>}
                  <span className="block">{t("dampak.terdampak", { distribusi: dampak.distribusi_aktif, pic: dampak.jumlah_pic })}</span>
                </span>
              )}
            </>
          )}
          confirmText={t("pemberian.form.simpanUbah")}
          busy={saving}
          onConfirm={simpanUbah}
          onCancel={() => setKonfirmasi(false)}
        />
      )}

      <Modal open={salinBuka} title={t("pemberian.form.salin.judul")} onClose={() => setSalinBuka(false)} busy={salinBusy}
        footer={(
          <button type="button" onClick={handleSalin} disabled={!salinId || salinBusy} className="btn btn-utama">
            {salinBusy ? t("umum.memuat") : t("pemberian.form.salin.salin")}
          </button>
        )}>
        <label htmlFor="salin-sumber" className={labelClass}>{t("pemberian.form.salin.sumber")}</label>
        <select id="salin-sumber" value={salinId} onChange={(e) => setSalinId(e.target.value)} className="isian">
          <option value="">{t("pemberian.form.salin.pilih")}</option>
          {sumberSalin.map((a) => (
            <option key={a.id} value={a.id}>
              {a.divisi.nama} · {t(`mode.${a.mode}`)} · {t("pemberian.paket.jumlah", { jumlah: a.paket_kolom.jumlah_kolom })}
            </option>
          ))}
        </select>
        <p className="text-xs text-redup mt-2">{t("pemberian.form.salin.info")}</p>
      </Modal>
    </div>
  );
}
