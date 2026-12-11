import { useState } from "react";
import { useTranslation } from "react-i18next";
import { userAPI } from "../../services/userAPI";
import { getErrorMessage } from "../../services/api";
import AlertBox from "../AlertBox";
import Modal from "../Modal";

// Admin HR mengetik password sementara (FR-011). Tidak ada email; Admin
// menyampaikan password sementara langsung ke user yang bersangkutan.
export default function ResetPasswordModal({ user, onClose, onSaved }) {
  const { t } = useTranslation();
  const [dataForm, setDataForm] = useState({ password: "", password_confirmation: "" });
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");

  const handleChange = (evt) => {
    const { name, value } = evt.target;
    setDataForm({ ...dataForm, [name]: value });
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    try {
      setSaving(true);
      setError("");
      await userAPI.resetPassword(user.id, dataForm);
      onSaved(t("pengguna.berhasil.direset", { nama: user.name }));
    } catch (err) {
      setError(getErrorMessage(err));
      setSaving(false);
    }
  };

  const inputClass =
    "isian";

  return (
    <Modal open title={t("pengguna.reset.judul")} onClose={onClose} busy={saving}>
      <p className="text-sm text-redup mb-4">{t("pengguna.reset.penjelasan", { nama: user.name })}</p>
      {error && <AlertBox type="error">{error}</AlertBox>}

      <form onSubmit={handleSubmit} className="space-y-4">
        <div>
          <label htmlFor="reset-password" className="block text-sm text-teks mb-1">{t("pengguna.reset.password")}</label>
          <input id="reset-password" name="password" type="password" value={dataForm.password} onChange={handleChange}
            required minLength={12} disabled={saving} autoComplete="new-password"
            aria-describedby="reset-aturan" className={inputClass} />
        </div>
        <div>
          <label htmlFor="reset-konfirmasi" className="block text-sm text-teks mb-1">{t("pengguna.reset.konfirmasi")}</label>
          <input id="reset-konfirmasi" name="password_confirmation" type="password" value={dataForm.password_confirmation}
            onChange={handleChange} required minLength={12} disabled={saving} autoComplete="new-password" className={inputClass} />
        </div>
        <p id="reset-aturan" className="text-xs text-redup">{t("pengguna.reset.aturan")}</p>

        <div className="flex justify-end gap-2">
          <button type="button" onClick={onClose} disabled={saving}
            className="btn btn-sekunder">
            {t("umum.batal")}
          </button>
          <button type="submit" disabled={saving}
            className="btn btn-utama">
            {saving ? t("umum.memproses") : t("pengguna.reset.tombol")}
          </button>
        </div>
      </form>
    </Modal>
  );
}
