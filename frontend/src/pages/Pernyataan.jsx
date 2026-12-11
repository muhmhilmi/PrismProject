import { useEffect, useState } from "react";
import { useOutletContext } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { pernyataanAPI } from "../services/pernyataanAPI";
import { getErrorDetail, getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import ConfirmDialog from "../components/ConfirmDialog";
import LoadingSpinner from "../components/LoadingSpinner";
import Modal from "../components/Modal";
import PesanError from "../components/PesanError";
import StatusBadge from "../components/StatusBadge";
import HeaderHalaman from "../components/HeaderHalaman";
import { formatWaktu } from "../utils/format";

const ISI_MIN = 100;
const ISI_MAKS = 5000;

// Template pernyataan kerahasiaan berversi (SCR-19, FR-062). Tidak ada ubah/hapus:
// perubahan redaksi = versi baru yang langsung aktif untuk unduhan berikutnya.
export default function Pernyataan() {
  const { t, i18n } = useTranslation();
  const { user } = useOutletContext();
  const canEdit = user.role === "admin_hr"; // tampilan saja; backend tetap mengecek

  const [daftar, setDaftar] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const [terpilihId, setTerpilihId] = useState(null);
  const [form, setForm] = useState(null); // null = tertutup, { isi_id, isi_en }
  const [konfirmasi, setKonfirmasi] = useState(false);
  const [saving, setSaving] = useState(false);
  const [errorForm, setErrorForm] = useState(null);
  const [muatUlang, setMuatUlang] = useState(0);

  useEffect(() => {
    let aktif = true;
    pernyataanAPI
      .fetchAll()
      .then((data) => {
        if (aktif) {
          setDaftar(data);
          setError("");
        }
      })
      .catch((err) => aktif && setError(getErrorMessage(err)))
      .finally(() => aktif && setLoading(false));
    return () => {
      aktif = false;
    };
  }, [muatUlang]);

  const aktifSekarang = daftar.find((p) => p.is_active);
  const terpilih = daftar.find((p) => p.id === terpilihId) ?? aktifSekarang ?? daftar[0];
  const versiBaru = (daftar[0]?.versi ?? 0) + 1;

  // Form dimulai dari teks versi aktif agar perubahan redaksi mudah dilakukan
  const bukaForm = () => {
    setErrorForm(null);
    setForm({ isi_id: aktifSekarang?.isi_id ?? "", isi_en: aktifSekarang?.isi_en ?? "" });
  };

  const simpan = async () => {
    try {
      setSaving(true);
      setErrorForm(null);
      const baru = await pernyataanAPI.create({ isi_id: form.isi_id.trim(), isi_en: form.isi_en.trim() });
      setForm(null);
      setTerpilihId(baru.id);
      setSuccess(t("pernyataan.berhasil", { versi: baru.versi }));
      setLoading(true);
      setMuatUlang((n) => n + 1);
    } catch (err) {
      setErrorForm(getErrorDetail(err));
    } finally {
      setSaving(false);
      setKonfirmasi(false);
    }
  };

  const panjangValid = (teks) => teks.trim().length >= ISI_MIN && teks.trim().length <= ISI_MAKS;
  const inputClass =
    "isian";

  return (
    <div className="mx-auto w-full max-w-6xl">
      <HeaderHalaman judul={t("pernyataan.judul")} istilah="pernyataan" penjelasan={t("pernyataan.penjelasan")}>
        {canEdit && !loading && (
          <button type="button" onClick={bukaForm} className="btn btn-utama">
            {t("pernyataan.tombolBaru")}
          </button>
        )}
      </HeaderHalaman>

      {error && <AlertBox type="error">{error}</AlertBox>}
      {success && <AlertBox type="success">{success}</AlertBox>}
      {loading && <LoadingSpinner text={t("pernyataan.memuat")} />}

      {!loading && terpilih && (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <ul className="kartu divide-y divide-garis h-fit" aria-label={t("pernyataan.daftarVersi")}>
            {daftar.map((p) => (
              <li key={p.id}>
                <button type="button" onClick={() => setTerpilihId(p.id)} aria-current={p.id === terpilih.id}
                  className={`w-full text-left p-4 ${p.id === terpilih.id ? "bg-utama-muda" : "hover:bg-permukaan"}`}>
                  <span className="flex items-center justify-between gap-2">
                    <span className="font-semibold">{t("pernyataan.versi", { versi: p.versi })}</span>
                    <StatusBadge status={p.is_active ? "aktif" : "nonaktif"} />
                  </span>
                  <span className="block text-xs text-redup mt-1">
                    {p.dibuat_oleh ? p.dibuat_oleh.name : t("pernyataan.dariSistem")} · {formatWaktu(p.created_at, i18n.language)}
                  </span>
                  <span className="block text-xs text-redup">{t("pernyataan.dipakai", { jumlah: p.jumlah_dipakai })}</span>
                </button>
              </li>
            ))}
          </ul>

          <section className="lg:col-span-2 kartu p-6 space-y-4" aria-label={t("pernyataan.versi", { versi: terpilih.versi })}>
            <div>
              <h3 className="font-semibold text-teks">{t("pernyataan.teksId")}</h3>
              <p className="mt-1 text-sm text-teks whitespace-pre-line">{terpilih.isi_id}</p>
            </div>
            <div>
              <h3 className="font-semibold text-teks">{t("pernyataan.teksEn")}</h3>
              <p className="mt-1 text-sm text-teks whitespace-pre-line">{terpilih.isi_en}</p>
            </div>
          </section>
        </div>
      )}

      {form && (
        <Modal open title={t("pernyataan.form.judul", { versi: versiBaru })} onClose={() => setForm(null)} busy={saving}
          footer={
            <>
              <button type="button" onClick={() => setForm(null)} disabled={saving}
                className="btn btn-sekunder">
                {t("umum.batal")}
              </button>
              <button type="button" onClick={() => setKonfirmasi(true)} disabled={saving || !panjangValid(form.isi_id) || !panjangValid(form.isi_en)}
                className="btn btn-utama">
                {t("pernyataan.form.simpan")}
              </button>
            </>
          }>
          {errorForm && <PesanError error={errorForm} />}
          {["isi_id", "isi_en"].map((kunci) => (
            <div key={kunci} className="mb-4">
              <label htmlFor={`form-${kunci}`} className="block text-sm text-teks mb-1">{t(`pernyataan.form.${kunci}`)}</label>
              <textarea id={`form-${kunci}`} value={form[kunci]} rows={6} maxLength={ISI_MAKS} disabled={saving}
                onChange={(e) => setForm({ ...form, [kunci]: e.target.value })} className={inputClass} />
              <p className="text-xs text-redup">{t("pernyataan.form.aturan", { min: ISI_MIN, jumlah: form[kunci].trim().length })}</p>
            </div>
          ))}
        </Modal>
      )}

      <ConfirmDialog
        open={konfirmasi}
        title={t("pernyataan.konfirmasi.judul")}
        message={t("pernyataan.konfirmasi.pesan", { versi: versiBaru })}
        confirmText={t("pernyataan.form.simpan")}
        busy={saving}
        onConfirm={simpan}
        onCancel={() => setKonfirmasi(false)}
      />
    </div>
  );
}
