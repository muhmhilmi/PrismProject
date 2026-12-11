import { useEffect, useState } from "react";
import { Link, useNavigate, useOutletContext, useParams } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { permintaanAPI } from "../services/permintaanAPI";
import { kolomAPI } from "../services/kolomAPI";
import { useToast } from "../utils/toast";
import { getErrorDetail, getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import ChecklistFieldKategori from "../components/ChecklistFieldKategori";
import ConfirmDialog from "../components/ConfirmDialog";
import FilterBarisEditor from "../components/FilterBarisEditor";
import { filterLengkap } from "../utils/filterBaris";
import HeaderHalaman from "../components/HeaderHalaman";
import LoadingSpinner from "../components/LoadingSpinner";
import PesanError from "../components/PesanError";
import RingkasanPermintaan from "../components/RingkasanPermintaan";
import SaranPencocokan from "../components/SaranPencocokan";
import SamarkanPilihan from "../components/SamarkanPilihan";
import StatusPermintaan from "../components/StatusPermintaan";
import { formatAngka, formatPeriode, formatWaktu } from "../utils/format";

// Tinjauan satu permintaan (FR-125). v4: tulisan PIC dicocokkan otomatis (fuzzy, tanpa ML) dengan
// kolom & nilai data; saran terbaik mengisi rancangan. Admin HR menerima, menambah, atau mengurangi.
export default function PermintaanDetail() {
  const { t, i18n } = useTranslation();
  const toast = useToast();
  const { id } = useParams();
  const navigate = useNavigate();
  const { user } = useOutletContext();
  const bolehPutuskan = user.role === "admin_hr";
  const bahasa = i18n.language;

  const [p, setP] = useState(null);
  const [kolomList, setKolomList] = useState([]);
  const [gagalMuat, setGagalMuat] = useState("");
  const [form, setForm] = useState(null);
  const [jumlah, setJumlah] = useState(null);
  const [proses, setProses] = useState(false);
  const [error, setError] = useState(null);
  const [tolakBuka, setTolakBuka] = useState(false);
  const [setujuBuka, setSetujuBuka] = useState(false);

  const isiForm = (data, kolom) => {
    if (!data.rancangan) return;
    const idDari = new Map(kolom.map((k) => [k.kode, k.id]));
    setForm({
      kolom_ids: data.rancangan.kolom.map((k) => idDari.get(k)).filter(Boolean),
      samarkan_ids: data.rancangan.samarkan.map((k) => idDari.get(k)).filter(Boolean),
      filter_baris: data.rancangan.filter_baris,
      mode: data.mode ?? "sekali",
      catatan: "",
    });
    setJumlah(data.jumlah_baris_rancangan);
  };

  useEffect(() => {
    let aktif = true;
    Promise.all([permintaanAPI.fetchById(id), bolehPutuskan ? kolomAPI.fetchAll() : Promise.resolve([])])
      .then(([data, kolom]) => {
        if (!aktif) return;
        setP(data);
        setKolomList(kolom.filter((k) => k.is_active));
        isiForm(data, kolom);
      })
      .catch((err) => aktif && setGagalMuat(getErrorMessage(err)));
    return () => {
      aktif = false;
    };
  }, [id, bolehPutuskan]);

  // Jumlah baris mengikuti filter yang sedang disusun
  const kunciFilter = JSON.stringify(filterLengkap(form?.filter_baris));
  useEffect(() => {
    if (!form || !bolehPutuskan || p?.status !== "menunggu") return undefined;
    let aktif = true;
    const jeda = setTimeout(() => {
      permintaanAPI.pratinjau(id, filterLengkap(form.filter_baris)).then((d) => aktif && setJumlah(d.jumlah_baris)).catch(() => {});
    }, 400);
    return () => {
      aktif = false;
      clearTimeout(jeda);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [kunciFilter]);

  const setujui = async () => {
    try {
      setProses(true);
      setError(null);
      await permintaanAPI.setujui(id, butuhSpesifikasi ? {
        kolom_ids: form.kolom_ids,
        samarkan_ids: form.samarkan_ids.filter((x) => form.kolom_ids.includes(x)),
        filter_baris: filterLengkap(form.filter_baris),
        mode: form.mode,
        catatan: form.catatan || null,
      } : { catatan: form?.catatan || null });
      navigate("/permintaan", { state: { pesan: t("permintaan.berhasilSetujui", { nomor: p.nomor }) } });
    } catch (err) {
      setError(getErrorDetail(err));
      setSetujuBuka(false);
      setProses(false);
    }
  };

  const tolak = async (alasan) => {
    try {
      setProses(true);
      await permintaanAPI.tolak(id, alasan);
      toast({ jenis: "info", judul: t("toast.permintaanDitolak"), pesan: `#${p.nomor}` });
      navigate("/permintaan");
    } catch (err) {
      setError(getErrorDetail(err));
      setTolakBuka(false);
      setProses(false);
    }
  };

  if (gagalMuat) return <AlertBox type="error">{gagalMuat}</AlertBox>;
  if (!p) return <LoadingSpinner text={t("umum.memuat")} />;

  const butuhSpesifikasi = ["akses_baru", "perubahan_cakupan"].includes(p.jenis);
  const kolomSaring = kolomList.filter((k) => k.dapat_difilter && (!k.lembar || k.lembar.is_utama)).map((k) => ({ kode: k.kode, nama: k.nama }));
  const namaKolom = (kode) => p.kolom_nama?.[kode] ?? kode;
  const menunggu = p.status === "menunggu";
  const label = "block text-sm font-semibold text-tinta mb-1";

  return (
    <div className="mx-auto w-full max-w-5xl space-y-4">
      <Link to="/permintaan" className="text-sm btn-tautan text-utama">← {t("permintaan.kembali")}</Link>
      <HeaderHalaman judul={t("permintaan.judulDetail", { nomor: p.nomor, jenis: t(`permintaan.jenis.${p.jenis}`) })} />
      {error && <PesanError error={error} />}

      <section className="kartu p-5 space-y-2 text-sm">
        <div className="flex flex-wrap items-center gap-2">
          <StatusPermintaan status={p.status} />
          <span className="text-redup">{p.divisi?.nama} · {p.pemohon?.name} · {formatWaktu(p.created_at, bahasa)}</span>
        </div>
        {p.kebutuhan && <p><span className="font-semibold">{t("permintaan.kebutuhan")}: </span>{p.kebutuhan}</p>}
        <p><span className="font-semibold">{t("permintaan.tujuan")}: </span>{p.tujuan}</p>
        {p.mode && <p><span className="font-semibold">{t("pemberian.form.mode")}: </span>{t(`mode.${p.mode}`)}</p>}
        {p.dataset && <p><span className="font-semibold">{t("pemberian.form.dataset")}: </span>{p.dataset.judul}</p>}
        {p.distribusi && <p><span className="font-semibold">{t("permintaan.distribusiAsal")}: </span>{p.distribusi.dataset.judul}</p>}
        <RingkasanPermintaan permintaan={p} className="" />
        {p.kolom_diminta.length > 0 && <p><span className="font-semibold">{t("permintaan.kolomDiminta")}: </span>{p.kolom_diminta.map(namaKolom).join(", ")}</p>}
        {p.alasan_keputusan && <p className="text-bahaya">{t("permintaan.alasanTolak")}: {p.alasan_keputusan}</p>}
        {p.diputuskan_oleh && <p className="text-redup">{t("permintaan.diputuskan", { nama: p.diputuskan_oleh.name, waktu: formatWaktu(p.diputuskan_pada, bahasa) })}</p>}
      </section>

      {p.saran && (
        <SaranPencocokan saran={p.saran} namaKolom={namaKolom} bisaUbah={bolehPutuskan && menunggu && Boolean(form)}
          kolomTerpilih={form?.kolom_ids ?? []} onUbahKolom={(ids) => setForm({ ...form, kolom_ids: ids })} />
      )}

      {bolehPutuskan && menunggu && (
        <section className="kartu p-5 space-y-4" aria-labelledby="judul-keputusan">
          <h3 id="judul-keputusan" className="font-bold text-tinta">{t("permintaan.keputusanJudul")}</h3>
          {butuhSpesifikasi && form && (
            <>
              {p.jenis === "akses_baru" && (
                <div className="max-w-xs">
                  <label htmlFor="keputusan-mode" className={label}>{t("pemberian.form.mode")}</label>
                  <select id="keputusan-mode" value={form.mode} onChange={(e) => setForm({ ...form, mode: e.target.value })} className="isian pl-2.5">
                    <option value="sekali">{t("mode.sekali")}</option>
                    <option value="recurring">{t("mode.recurring")}</option>
                  </select>
                </div>
              )}
              <FilterBarisEditor filter={form.filter_baris} kolom={kolomSaring} disabled={proses}
                muatNilai={(kode) => kolomAPI.nilai(kolomList.find((k) => k.kode === kode).id, p.dataset_acuan?.id)}
                onChange={(f) => setForm({ ...form, filter_baris: f })} />
              {p.dataset_acuan && (
                <p className="text-sm" aria-live="polite">
                  {t("permintaan.jumlahBaris", {
                    jumlah: formatAngka(jumlah ?? 0, bahasa), total: formatAngka(p.dataset_acuan.jumlah_baris ?? 0, bahasa),
                    dataset: `${p.dataset_acuan.judul} (${formatPeriode(p.dataset_acuan.periode, bahasa)})`,
                  })}
                </p>
              )}
              <div>
                <p className="text-sm font-semibold text-tinta mb-2">{t("pemberian.form.pilihField")}</p>
                <ChecklistFieldKategori kolom={kolomList} selected={form.kolom_ids} disabled={proses}
                  onChange={(ids) => setForm({ ...form, kolom_ids: ids })} />
              </div>
              <SamarkanPilihan kolom={kolomList.filter((k) => form.kolom_ids.includes(k.id))} selected={form.samarkan_ids}
                onChange={(ids) => setForm({ ...form, samarkan_ids: ids })} disabled={proses} />
            </>
          )}
          <div>
            <label htmlFor="keputusan-catatan" className={label}>{t("pemberian.form.catatan")}</label>
            <input id="keputusan-catatan" value={form?.catatan ?? ""} maxLength={300} className="isian"
              onChange={(e) => setForm({ ...(form ?? {}), catatan: e.target.value })} />
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setTolakBuka(true)} disabled={proses} className="btn btn-sekunder">{t("permintaan.tolak")}</button>
            <button type="button" onClick={() => setSetujuBuka(true)} disabled={proses || (butuhSpesifikasi && !form?.kolom_ids.length)} className="btn btn-utama">
              {t("permintaan.setujui")}
            </button>
          </div>
        </section>
      )}

      <ConfirmDialog open={tolakBuka} title={t("permintaan.tolakJudul")} message={t("permintaan.tolakPesan")} confirmText={t("permintaan.tolak")}
        danger requireReason busy={proses} onConfirm={tolak} onCancel={() => setTolakBuka(false)} />
      <ConfirmDialog open={setujuBuka} title={t("permintaan.setujuiJudul")} busy={proses} confirmText={t("permintaan.setujui")}
        message={t(`permintaan.setujuiPesan.${p.jenis}`, { divisi: p.divisi?.nama })} onConfirm={setujui} onCancel={() => setSetujuBuka(false)} />
    </div>
  );
}
