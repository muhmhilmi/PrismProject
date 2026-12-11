import { useState } from "react";
import { useTranslation } from "react-i18next";
import { divisiAPI } from "../../services/divisiAPI";
import { getErrorMessage } from "../../services/api";
import AlertBox from "../AlertBox";
import Modal from "../Modal";

// Form tambah (divisi = null) atau ubah divisi. Error validasi tampil di dalam modal,
// dan modal tetap terbuka sampai penyimpanan berhasil.
export default function FormDivisiModal({ divisi, onClose, onSaved }) {
  const { t } = useTranslation();
  const modeUbah = divisi !== null;

  const [dataForm, setDataForm] = useState({ kode: divisi?.kode ?? "", nama: divisi?.nama ?? "" });
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");

  const handleChange = (evt) => {
    const { name, value } = evt.target;
    setDataForm({ ...dataForm, [name]: value });
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    const payload = { kode: dataForm.kode || null, nama: dataForm.nama };

    try {
      setSaving(true);
      setError("");
      if (modeUbah) {
        await divisiAPI.update(divisi.id, payload);
        onSaved(t("divisi.berhasilDiperbarui"));
      } else {
        await divisiAPI.create(payload);
        onSaved(t("divisi.berhasilDitambahkan"));
      }
    } catch (err) {
      setError(getErrorMessage(err));
      setSaving(false);
    }
  };

  const labelClass = "block text-sm font-semibold text-tinta mb-1";

  return (
    <Modal open title={modeUbah ? t("divisi.formUbah") : t("divisi.formTambah")} onClose={onClose} busy={saving}>
      {error && <AlertBox type="error">{error}</AlertBox>}

      <form onSubmit={handleSubmit} className="space-y-4">
        <div>
          <label htmlFor="kode" className={labelClass}>{t("divisi.kodeOpsional")}</label>
          <input id="kode" name="kode" value={dataForm.kode} onChange={handleChange} maxLength={20} disabled={saving} className="isian" />
        </div>
        <div>
          <label htmlFor="nama" className={labelClass}>{t("divisi.namaDivisi")}</label>
          <input id="nama" name="nama" value={dataForm.nama} onChange={handleChange} required disabled={saving} className="isian" />
          {modeUbah && <p className="text-xs text-redup mt-1">{t("divisi.catatanRiwayat")}</p>}
        </div>

        <div className="flex justify-end gap-3">
          <button type="button" onClick={onClose} disabled={saving} className="btn btn-sekunder">{t("umum.batal")}</button>
          <button type="submit" disabled={saving} className="btn btn-utama">{saving ? t("umum.menyimpan") : t("divisi.tombolSimpan")}</button>
        </div>
      </form>
    </Modal>
  );
}
