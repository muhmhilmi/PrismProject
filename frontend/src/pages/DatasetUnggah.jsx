import { useEffect, useRef, useState } from "react";
import { Link, useLocation, useNavigate } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { LuCloudUpload, LuFileSpreadsheet, LuInfo, LuTrash2 } from "react-icons/lu";
import { datasetAPI } from "../services/datasetAPI";
import { getErrorDetail } from "../services/api";
import AlertBox from "../components/AlertBox";
import PesanError from "../components/PesanError";
import PenandaTahap from "../components/dataset/PenandaTahap";
import HeaderHalaman from "../components/HeaderHalaman";
import { formatPeriode, formatUkuran } from "../utils/format";

// v3: file bulanan berisi puluhan sheet (batas server sama, prism.maks_ukuran_unggah_kb)
const UKURAN_MAKS = 100 * 1024 * 1024;
const KETENTUAN = ["header", "nip", "format", "sheet"];

// Bulan berjalan menurut jam komputer pengguna (WIB), format input type="month"
const bulanIni = () => {
  const sekarang = new Date();
  return `${sekarang.getFullYear()}-${String(sekarang.getMonth() + 1).padStart(2, "0")}`;
};

// Tahap 1 unggah dataset (SCR-10). Server hanya membaca header; isi diimpor
// setelah pemetaan kolom ditinjau di Tahap 2.
export default function DatasetUnggah() {
  const { t, i18n } = useTranslation();
  const navigate = useNavigate();
  const location = useLocation();
  const inputFile = useRef(null);

  const [dataForm, setDataForm] = useState({ judul: "", periode: bulanIni(), file: null });
  const [ubahJudul, setUbahJudul] = useState(false);
  const [judulDiubah, setJudulDiubah] = useState(false);
  const [progres, setProgres] = useState(null);
  const [error, setError] = useState(null);
  const [diseret, setDiseret] = useState(false);
  const [pesan] = useState(() => location.state?.pesan ?? "");

  const sibuk = progres !== null;

  // Pesan dari tahap sebelumnya cukup tampil sekali
  useEffect(() => {
    if (location.state?.pesan) navigate(location.pathname, { replace: true, state: null });
  }, [location, navigate]);

  // Peringatan browser bila halaman ditutup saat file masih dikirim/dibaca
  useEffect(() => {
    if (!sibuk) return undefined;
    const cegah = (e) => {
      e.preventDefault();
      e.returnValue = "";
    };
    window.addEventListener("beforeunload", cegah);
    return () => window.removeEventListener("beforeunload", cegah);
  }, [sibuk]);

  // v5: file bisa berisi data apa saja (Data Pegawai, LHKPN, …): judul awal diambil dari nama file
  const namaDariFile = (file) => file?.name.replace(/\.xlsx$/i, "").replace(/[_]+/g, " ").replace(/\s+/g, " ").trim().slice(0, 150);
  const judulOtomatis = (periode, file) => namaDariFile(file)
    || (periode ? t("unggah.judulOtomatis", { periode: formatPeriode(periode, i18n.language) }) : "");
  const judul = judulDiubah ? dataForm.judul : judulOtomatis(dataForm.periode, dataForm.file);

  const handleChange = (evt) => {
    const { name, value } = evt.target;
    if (name === "judul") setJudulDiubah(true);
    setDataForm({ ...dataForm, [name]: value });
  };

  // Cek ringan di browser agar tidak menunggu unggah file yang pasti ditolak
  const alasanTolak = (file) => {
    if (!file.name.toLowerCase().endsWith(".xlsx")) return t("unggah.bukanXlsx");
    if (file.size > UKURAN_MAKS) return t("error.fileTerlaluBesar");
    return null;
  };

  const pilihFile = (file) => {
    if (!file) return;
    const alasan = alasanTolak(file);
    setError(alasan ? { pesan: alasan, rincian: [] } : null);
    setDataForm((f) => ({ ...f, file: alasan ? null : file }));
    // Dikosongkan agar berkas yang sama bisa dipilih lagi setelah dihapus
    if (inputFile.current) inputFile.current.value = "";
  };

  const handleDrop = (e) => {
    e.preventDefault();
    setDiseret(false);
    if (!sibuk) pilihFile(e.dataTransfer.files[0]);
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    try {
      setError(null);
      setProgres(0);
      const dataset = await datasetAPI.unggah({ judul: judul.trim(), periode: dataForm.periode, file: dataForm.file }, setProgres);
      navigate(`/dataset/${dataset.id}`, { state: { peringatan: dataset.peringatan ?? [] } });
    } catch (err) {
      setError(getErrorDetail(err));
      setProgres(null);
    }
  };

  const labelClass = "block text-sm font-semibold text-tinta mb-1";
  const { file } = dataForm;

  return (
    <form onSubmit={handleSubmit} className="mx-auto w-full max-w-3xl space-y-6">
      <PenandaTahap aktif={1} />

      <HeaderHalaman judul={t("unggah.judul")} />

      {pesan && <AlertBox type="success">{pesan}</AlertBox>}
      {error && <PesanError error={error} />}

      <div className="kartu p-6 space-y-5">
        <div>
          <label htmlFor="periode" className={labelClass}>{t("unggah.periode")}</label>
          <input id="periode" name="periode" type="month" value={dataForm.periode} onChange={handleChange} required disabled={sibuk} className="isian" />
          {!ubahJudul && (
            <button type="button" onClick={() => setUbahJudul(true)} disabled={sibuk} className="mt-1 text-xs text-utama underline">
              {t("unggah.ubahJudul")}
            </button>
          )}
        </div>

        {ubahJudul && (
          <div>
            <label htmlFor="judul" className={labelClass}>{t("unggah.judulDataset")}</label>
            {/* Tombol pemicunya hilang saat dibuka, jadi fokus dipindahkan ke isian ini */}
            <input id="judul" name="judul" value={judul} onChange={handleChange} required maxLength={150} disabled={sibuk} autoFocus className="isian" />
          </div>
        )}

        <div onDragOver={(e) => { e.preventDefault(); if (!sibuk) setDiseret(true); }} onDragLeave={() => setDiseret(false)} onDrop={handleDrop}
          className={`rounded-kartu border-2 border-dashed p-8 text-center ${diseret ? "border-cyan bg-utama-muda" : "border-garis"}`}>
          <LuCloudUpload aria-hidden="true" className="mx-auto mb-2 text-4xl text-utama" />
          <p className="font-semibold text-tinta">
            {t("unggah.tarik")}{" "}
            {/* Tanpa "required": tombol Lanjut sudah nonaktif selama belum ada file */}
            <input ref={inputFile} id="file" type="file" onChange={(e) => pilihFile(e.target.files[0])} disabled={sibuk}
              accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" className="peer sr-only" />
            <label htmlFor="file" className="cursor-pointer text-utama underline peer-focus-visible:outline-2 peer-focus-visible:outline-cyan">
              {t("unggah.file")}
            </label>
          </p>
          <p className="text-xs text-redup mt-1">{t("unggah.maks")}</p>
        </div>

        <div aria-live="polite">
          {file && (
            <div className="flex items-center gap-3 rounded-isian bg-utama-muda p-3">
              <LuFileSpreadsheet aria-hidden="true" className="shrink-0 text-2xl text-utama" />
              <div className="min-w-0 flex-1">
                <p className="font-semibold text-tinta truncate">{file.name}</p>
                <p className="text-xs text-redup">{formatUkuran(file.size, i18n.language)}</p>
              </div>
              <button type="button" onClick={() => setDataForm((f) => ({ ...f, file: null }))} disabled={sibuk}
                aria-label={t("unggah.hapusFile", { nama: file.name })} className="rounded-lg p-2 text-bahaya disabled:opacity-50">
                <LuTrash2 aria-hidden="true" />
              </button>
            </div>
          )}
        </div>

        <details className="text-sm">
          <summary className="inline-flex cursor-pointer items-center gap-1 font-semibold text-utama">
            <LuInfo aria-hidden="true" />{t("unggah.ketentuan.judul")}
          </summary>
          <ul className="mt-2 list-disc list-inside space-y-1 text-teks">
            {KETENTUAN.map((k) => <li key={k}>{t(`unggah.ketentuan.${k}`)}</li>)}
          </ul>
        </details>
      </div>

      <div className="flex items-center justify-end gap-3">
        {sibuk && (
          <p className="mr-auto text-sm text-redup" aria-live="polite">
            {progres < 100 ? t("unggah.mengunggah", { persen: progres }) : t("unggah.membacaHeader")}
          </p>
        )}
        <Link to="/dataset" className="btn btn-sekunder">{t("tahapUnggah.kembali")}</Link>
        <button type="submit" disabled={sibuk || !file} className="btn btn-utama">
          {sibuk ? t("umum.memproses") : t("tahapUnggah.lanjut")}
        </button>
      </div>
    </form>
  );
}
