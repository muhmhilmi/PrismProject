import { useEffect, useId, useState } from "react";
import { useSearchParams } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { LuPlus } from "react-icons/lu";
import { permintaanAPI } from "../services/permintaanAPI";
import { katalogAPI } from "../services/katalogAPI";
import { dataSayaAPI } from "../services/dataSayaAPI";
import { getErrorDetail, getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import EmptyState from "../components/EmptyState";
import HeaderHalaman from "../components/HeaderHalaman";
import IsianFrasa from "../components/IsianFrasa";
import LoadingSpinner from "../components/LoadingSpinner";
import Modal from "../components/Modal";
import Pagination from "../components/Pagination";
import PesanError from "../components/PesanError";
import RingkasanPermintaan from "../components/RingkasanPermintaan";
import StatusPermintaan from "../components/StatusPermintaan";
import { formatPeriode, formatWaktu } from "../utils/format";

const JENIS = ["akses_baru", "perpanjangan", "perubahan_cakupan", "pencabutan"];
const KOSONG = { jenis: "akses_baru", kebutuhan: "", kriteria: [], data_diminta: [], mode: "sekali", dataset_id: "", distribusi_id: "", pemberian_akses_id: "", tujuan: "" };

// Permintaan data PIC ke Admin HR (FR-120). v4: PIC menulis kriteria pegawai & data yang dibutuhkan
// dengan kata-kata sendiri — daftar kolom tidak pernah ditampilkan (struktur data rahasia perusahaan).
// Pencocokan otomatis menyarankan kolom & syarat kepada Admin HR, yang memeriksa dan memutuskan.
export default function PermintaanSaya() {
  const { t, i18n } = useTranslation();
  const [params, setParams] = useSearchParams();
  const [halaman, setHalaman] = useState(1);
  const [daftar, setDaftar] = useState(null);
  const [error, setError] = useState("");
  const [sukses, setSukses] = useState("");
  const [formBuka, setFormBuka] = useState(params.get("baru") === "1");
  const [muatUlang, setMuatUlang] = useState(0);
  const bahasa = i18n.language;

  useEffect(() => {
    let aktif = true;
    permintaanAPI.fetchAll({ page: halaman }).then((d) => aktif && setDaftar(d)).catch((err) => aktif && setError(getErrorMessage(err)));
    return () => {
      aktif = false;
    };
  }, [halaman, muatUlang]);

  const batalkan = async (id) => {
    try {
      await permintaanAPI.batalkan(id);
      setMuatUlang((n) => n + 1);
    } catch (err) {
      setError(getErrorMessage(err));
    }
  };

  const tutupForm = () => {
    setFormBuka(false);
    if (params.get("baru")) setParams({});
  };

  return (
    <div className="mx-auto w-full max-w-5xl space-y-6">
      <HeaderHalaman judul={t("permintaan.judulSaya")} istilah="permintaan" penjelasan={t("permintaan.penjelasanSaya")}>
        <button type="button" onClick={() => setFormBuka(true)} className="btn btn-utama"><LuPlus aria-hidden="true" />{t("permintaan.ajukan")}</button>
      </HeaderHalaman>

      {error && <AlertBox type="error">{error}</AlertBox>}
      {sukses && <AlertBox type="success">{sukses}</AlertBox>}
      {!daftar && !error && <LoadingSpinner text={t("umum.memuat")} />}

      {daftar && daftar.data.length === 0 && <div className="kartu"><EmptyState text={t("permintaan.kosong")} /></div>}
      {daftar && daftar.data.length > 0 && (
        <ul className="space-y-3">
          {daftar.data.map((p) => (
            <li key={p.id} className="kartu p-4 space-y-1">
              <div className="flex flex-wrap items-center gap-2">
                <span className="font-bold text-tinta">#{p.nomor} · {t(`permintaan.jenis.${p.jenis}`)}</span>
                <StatusPermintaan status={p.status} />
                <span className="text-xs text-redup">{p.pemohon?.name} · {formatWaktu(p.created_at, bahasa)}</span>
              </div>
              {p.kebutuhan && <p className="text-sm text-tinta">{p.kebutuhan}</p>}
              <RingkasanPermintaan permintaan={p} />
              <p className="text-xs text-redup">{t("permintaan.tujuan")}: {p.tujuan}</p>
              {p.alasan_keputusan && <p className="text-sm text-bahaya">{t("permintaan.alasanTolak")}: {p.alasan_keputusan}</p>}
              {p.status === "disetujui" && <p className="text-sm text-sukses">{t("permintaan.disetujuiInfo")}</p>}
              {p.status === "menunggu" && (
                <button type="button" onClick={() => batalkan(p.id)} className="btn-tautan text-xs text-bahaya">{t("permintaan.batalkan")}</button>
              )}
            </li>
          ))}
        </ul>
      )}
      {daftar && <Pagination meta={daftar} onPageChange={setHalaman} />}

      {formBuka && (
        <FormPermintaan onClose={tutupForm} onTerkirim={(p) => {
          tutupForm();
          setSukses(t("permintaan.terkirim", { nomor: p.nomor }));
          setHalaman(1);
          setMuatUlang((n) => n + 1);
        }} />
      )}
    </div>
  );
}

function FormPermintaan({ onClose, onTerkirim }) {
  const { t, i18n } = useTranslation();
  const id = useId();
  const [form, setForm] = useState(KOSONG);
  const [katalog, setKatalog] = useState(null);
  const [distribusi, setDistribusi] = useState([]);
  const [proses, setProses] = useState(false);
  const [error, setError] = useState(null);

  useEffect(() => {
    let aktif = true;
    Promise.all([katalogAPI.fetch(), dataSayaAPI.fetchAll(true)])
      .then(([k, d]) => {
        if (!aktif) return;
        setKatalog(k);
        setDistribusi(d);
      })
      .catch((err) => aktif && setError(getErrorDetail(err)));
    return () => {
      aktif = false;
    };
  }, []);

  const ubah = (nama, nilai) => setForm((f) => ({ ...f, [nama]: nilai }));

  const kirim = async (e) => {
    e.preventDefault();
    try {
      setProses(true);
      setError(null);
      const data = { jenis: form.jenis, tujuan: form.tujuan };
      if (form.jenis === "akses_baru") {
        Object.assign(data, { kebutuhan: form.kebutuhan, kriteria: form.kriteria, data_diminta: form.data_diminta, mode: form.mode, dataset_id: form.mode === "sekali" ? form.dataset_id || null : null });
      }
      if (form.jenis === "perpanjangan") data.distribusi_id = form.distribusi_id;
      if (["perubahan_cakupan", "pencabutan"].includes(form.jenis)) data.pemberian_akses_id = form.pemberian_akses_id;
      if (form.jenis === "perubahan_cakupan") Object.assign(data, { kriteria: form.kriteria, data_diminta: form.data_diminta });
      onTerkirim(await permintaanAPI.create(data));
    } catch (err) {
      setError(getErrorDetail(err));
      setProses(false);
    }
  };

  const bahasa = i18n.language;
  const pakaiKriteria = ["akses_baru", "perubahan_cakupan"].includes(form.jenis);
  const tujuanCukup = form.tujuan.trim().length >= 20;
  const targetAda = (form.jenis === "perpanjangan" && form.distribusi_id) || (["perubahan_cakupan", "pencabutan"].includes(form.jenis) && form.pemberian_akses_id)
    || (form.jenis === "akses_baru" && form.kebutuhan.trim() && (form.kriteria.length || form.data_diminta.length));
  const label = "block text-sm font-semibold text-tinta mb-1";

  return (
    <Modal open title={t("permintaan.formJudul")} onClose={onClose} busy={proses}
      footer={(
        <>
          <button type="button" onClick={onClose} disabled={proses} className="btn btn-sekunder">{t("umum.batal")}</button>
          <button type="submit" form={`${id}-form`} disabled={proses || !tujuanCukup || !targetAda} className="btn btn-utama">
            {proses ? t("umum.memproses") : t("permintaan.kirim")}
          </button>
        </>
      )}>
      {!katalog && !error && <LoadingSpinner text={t("umum.memuat")} />}
      {error && <PesanError error={error} />}
      {katalog && (
        <form id={`${id}-form`} onSubmit={kirim} className="space-y-4">
          <div>
            <label htmlFor={`${id}-jenis`} className={label}>{t("permintaan.jenisLabel")}</label>
            <select id={`${id}-jenis`} value={form.jenis} onChange={(e) => ubah("jenis", e.target.value)} className="isian pl-2.5">
              {JENIS.map((j) => <option key={j} value={j}>{t(`permintaan.jenis.${j}`)}</option>)}
            </select>
            <p className="text-xs text-redup mt-1">{t(`permintaan.jenisInfo.${form.jenis}`)}</p>
          </div>

          {form.jenis === "akses_baru" && (
            <>
              <div>
                <label htmlFor={`${id}-kebutuhan`} className={label}>{t("permintaan.kebutuhan")}</label>
                <input id={`${id}-kebutuhan`} value={form.kebutuhan} onChange={(e) => ubah("kebutuhan", e.target.value)} maxLength={500}
                  placeholder={t("permintaan.kebutuhanContoh")} className="isian" />
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label htmlFor={`${id}-mode`} className={label}>{t("pemberian.form.mode")}</label>
                  <select id={`${id}-mode`} value={form.mode} onChange={(e) => ubah("mode", e.target.value)} className="isian pl-2.5">
                    <option value="sekali">{t("mode.sekali")}</option>
                    <option value="recurring">{t("mode.recurring")}</option>
                  </select>
                </div>
                {form.mode === "sekali" && (
                  <div>
                    <label htmlFor={`${id}-dataset`} className={label}>{t("pemberian.form.dataset")}</label>
                    <select id={`${id}-dataset`} value={form.dataset_id} onChange={(e) => ubah("dataset_id", e.target.value)} className="isian pl-2.5">
                      <option value="">{t("permintaan.datasetTerbaru")}</option>
                      {katalog.dataset_terbit.map((d) => <option key={d.id} value={d.id}>{d.judul} ({formatPeriode(d.periode, bahasa)})</option>)}
                    </select>
                  </div>
                )}
              </div>
            </>
          )}

          {form.jenis === "perpanjangan" && (
            <div>
              <label htmlFor={`${id}-distribusi`} className={label}>{t("permintaan.pilihDistribusi")}</label>
              <select id={`${id}-distribusi`} value={form.distribusi_id} onChange={(e) => ubah("distribusi_id", e.target.value)} className="isian pl-2.5">
                <option value="">—</option>
                {distribusi.map((d) => <option key={d.id} value={d.id}>{d.dataset.judul} · {t(`status.${d.status_efektif}`, { defaultValue: d.status_efektif })}</option>)}
              </select>
            </div>
          )}

          {["perubahan_cakupan", "pencabutan"].includes(form.jenis) && (
            <div>
              <label htmlFor={`${id}-akses`} className={label}>{t("permintaan.pilihAkses")}</label>
              <select id={`${id}-akses`} value={form.pemberian_akses_id} onChange={(e) => ubah("pemberian_akses_id", e.target.value)} className="isian pl-2.5">
                <option value="">—</option>
                {katalog.akses.map((a) => (
                  <option key={a.id} value={a.id}>{t(`mode.${a.mode}`)} · {t("permintaan.jumlahKolom", { jumlah: a.kolom.length })}{a.dataset ? ` · ${a.dataset.judul}` : ""}</option>
                ))}
              </select>
            </div>
          )}

          {pakaiKriteria && (
            <div className="space-y-4 rounded-kartu border border-garis bg-latar/60 p-4">
              <IsianFrasa id={`${id}-data`} label={t("permintaan.dataLabel")} bantuan={t("permintaan.dataBantuan")}
                contoh={t("permintaan.dataContoh")} nilai={form.data_diminta} maks={50} disabled={proses}
                onChange={(v) => ubah("data_diminta", v)} />
              <IsianFrasa id={`${id}-kriteria`} label={t("permintaan.kriteriaLabel")} bantuan={t("permintaan.kriteriaBantuan")}
                contoh={t("permintaan.kriteriaContoh")} nilai={form.kriteria} disabled={proses}
                onChange={(v) => ubah("kriteria", v)} />
              <p className="text-xs text-redup">{t("permintaan.dicocokkanAdmin")}</p>
            </div>
          )}

          <div>
            <label htmlFor={`${id}-tujuan`} className={label}>{form.jenis === "pencabutan" ? t("permintaan.alasan") : t("permintaan.tujuan")}</label>
            <textarea id={`${id}-tujuan`} value={form.tujuan} onChange={(e) => ubah("tujuan", e.target.value)} rows={3} maxLength={2000}
              autoComplete="off" className="isian" />
            <p className="text-xs text-redup">{t("pernyataanModal.tujuanBantuan", { min: 20 })}</p>
          </div>
        </form>
      )}
    </Modal>
  );
}

