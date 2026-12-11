import { useState } from "react";
import { useTranslation } from "react-i18next";
import { kolomAPI } from "../../services/kolomAPI";
import { getErrorMessage } from "../../services/api";
import AlertBox from "../AlertBox";
import Modal from "../Modal";
import { KATEGORI_KOLOM } from "../../utils/kategoriKolom";

const KLASIFIKASI = ["umum", "pribadi", "sensitif"];
const TIPE_DATA = ["teks", "tanggal", "angka"];

// Form tambah (kolom = null) atau ubah Master Kolom. Kode kolom tidak bisa diubah (BR-020).
export default function FormKolomModal({ kolom, onClose, onSaved }) {
  const { t } = useTranslation();
  const modeUbah = kolom !== null;

  const [dataForm, setDataForm] = useState({
    nama: kolom?.nama ?? "",
    // Kolom baru default sensitif sampai Admin HR menilainya lain (BR-023)
    klasifikasi: kolom?.klasifikasi ?? "sensitif",
    tipe_data: kolom?.tipe_data ?? "teks",
    kategori: kolom?.kategori ?? "lainnya",
    urutan: kolom?.urutan ?? "",
    keterangan: kolom?.keterangan ?? "",
    // FR-130: nilai kolom boleh dipakai sebagai syarat baris & ringkasan
    dapat_difilter: kolom?.dapat_difilter ?? false,
  });
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");

  const handleChange = (evt) => {
    const { name, value } = evt.target;
    setDataForm({ ...dataForm, [name]: value });
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    const payload = {
      ...dataForm,
      urutan: dataForm.urutan === "" ? null : Number(dataForm.urutan),
      keterangan: dataForm.keterangan.trim() === "" ? null : dataForm.keterangan,
    };

    try {
      setSaving(true);
      setError("");
      if (modeUbah) {
        await kolomAPI.update(kolom.id, payload);
        onSaved(t("kolom.berhasil.diperbarui"));
      } else {
        await kolomAPI.create(payload);
        onSaved(t("kolom.berhasil.ditambahkan"));
      }
    } catch (err) {
      setError(getErrorMessage(err));
      setSaving(false);
    }
  };

  const namaBerubah = modeUbah && dataForm.nama.trim() !== kolom.nama;
  const inputClass =
    "isian";
  const labelClass = "block text-sm text-teks mb-1";

  return (
    <Modal open title={modeUbah ? t("kolom.form.judulUbah") : t("kolom.form.judulTambah")} onClose={onClose} busy={saving}>
      {error && <AlertBox type="error">{error}</AlertBox>}
      {modeUbah && <p className="text-sm text-redup mb-4">{t("kolom.form.kode", { kode: kolom.kode })}</p>}

      <form onSubmit={handleSubmit} className="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div className="md:col-span-3">
          <label htmlFor="nama" className={labelClass}>{t("kolom.form.nama")}</label>
          <input id="nama" name="nama" value={dataForm.nama} onChange={handleChange}
            required maxLength={255} disabled={saving} aria-describedby={namaBerubah ? "info-rename" : undefined}
            className={inputClass} />
          {namaBerubah && (
            <p id="info-rename" className="text-xs text-peringatan mt-1">{t("kolom.form.infoRename", { nama: kolom.nama })}</p>
          )}
        </div>
        <div>
          <label htmlFor="klasifikasi" className={labelClass}>{t("kolom.form.klasifikasi")}</label>
          <select id="klasifikasi" name="klasifikasi" value={dataForm.klasifikasi} onChange={handleChange}
            disabled={saving} className={inputClass}>
            {KLASIFIKASI.map((k) => <option key={k} value={k}>{t(`klasifikasi.${k}`)}</option>)}
          </select>
        </div>
        <div>
          <label htmlFor="tipe_data" className={labelClass}>{t("kolom.form.tipeData")}</label>
          <select id="tipe_data" name="tipe_data" value={dataForm.tipe_data} onChange={handleChange}
            disabled={saving} className={inputClass}>
            {TIPE_DATA.map((tipe) => <option key={tipe} value={tipe}>{t(`tipeData.${tipe}`)}</option>)}
          </select>
        </div>
        <div>
          <label htmlFor="urutan" className={labelClass}>{t("kolom.form.urutan")}</label>
          <input id="urutan" name="urutan" type="number" min={1} value={dataForm.urutan} onChange={handleChange}
            placeholder={modeUbah ? "" : t("kolom.form.urutanOtomatis")} disabled={saving} className={inputClass} />
        </div>
        <div className="md:col-span-3">
          <label htmlFor="kategori" className={labelClass}>{t("kolom.form.kategori")}</label>
          <select id="kategori" name="kategori" value={dataForm.kategori} onChange={handleChange}
            disabled={saving} className={inputClass}>
            {KATEGORI_KOLOM.map((k) => <option key={k} value={k}>{t(`kategoriKolom.${k}`)}</option>)}
          </select>
        </div>
        <div className="md:col-span-3">
          <label htmlFor="keterangan" className={labelClass}>{t("kolom.form.keterangan")}</label>
          <textarea id="keterangan" name="keterangan" value={dataForm.keterangan} onChange={handleChange}
            rows={2} maxLength={1000} disabled={saving} className={inputClass} />
        </div>
        <div className="md:col-span-3">
          <label className="flex items-start gap-2 text-sm text-tinta">
            <input type="checkbox" checked={dataForm.dapat_difilter} disabled={saving} className="mt-1"
              onChange={(e) => setDataForm({ ...dataForm, dapat_difilter: e.target.checked })} />
            <span>
              {t("kolom.form.dapatDifilter")}
              <span className="block text-xs text-redup">{t("kolom.form.dapatDifilterInfo")}</span>
            </span>
          </label>
        </div>

        <div className="md:col-span-3 flex justify-end gap-2">
          <button type="button" onClick={onClose} disabled={saving}
            className="btn btn-sekunder">
            {t("umum.batal")}
          </button>
          <button type="submit" disabled={saving}
            className="btn btn-utama">
            {saving ? t("umum.menyimpan") : t("kolom.form.simpan")}
          </button>
        </div>
      </form>
    </Modal>
  );
}
