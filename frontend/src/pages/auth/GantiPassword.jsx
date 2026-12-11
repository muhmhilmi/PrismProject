import { useState } from "react";
import { useNavigate, useOutletContext } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { authAPI } from "../../services/authAPI";
import { getErrorMessage } from "../../services/api";
import AlertBox from "../../components/AlertBox";
import HeaderHalaman from "../../components/HeaderHalaman";

const formKosong = { password_lama: "", password: "", password_confirmation: "" };

// Ganti password sendiri (FR-012). Wajib dipakai akun baru/hasil reset sebelum
// fitur lain bisa dibuka; bisa juga dipakai kapan saja lewat menu profil.
export default function GantiPassword() {
  const { user, setUser } = useOutletContext();
  const navigate = useNavigate();
  const { t } = useTranslation();
  const [dataForm, setDataForm] = useState(formKosong);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");

  const handleChange = (evt) => {
    const { name, value } = evt.target;
    setDataForm({ ...dataForm, [name]: value });
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    if (dataForm.password !== dataForm.password_confirmation) {
      setError(t("gantiPassword.konfirmasiBeda"));
      return;
    }

    try {
      setSaving(true);
      setError("");
      setUser(await authAPI.gantiPassword(dataForm));
      navigate("/", { replace: true, state: { pesan: t("gantiPassword.berhasil") } });
    } catch (err) {
      setError(getErrorMessage(err));
      setDataForm(formKosong);
      setSaving(false);
    }
  };

  const inputClass =
    "isian";
  const labelClass = "block text-sm font-medium text-teks mb-1";

  return (
    <div className="max-w-md">
      <HeaderHalaman judul={t("gantiPassword.judul")} />

      {user.must_change_password && <AlertBox type="info">{t("gantiPassword.wajib")}</AlertBox>}
      {error && <AlertBox type="error">{error}</AlertBox>}

      <form onSubmit={handleSubmit} className="kartu p-6 space-y-5">
        <div>
          <label htmlFor="password_lama" className={labelClass}>{t("gantiPassword.passwordLama")}</label>
          <input id="password_lama" name="password_lama" type="password" value={dataForm.password_lama}
            onChange={handleChange} required disabled={saving} autoComplete="current-password" className={inputClass} />
        </div>
        <div>
          <label htmlFor="password" className={labelClass}>{t("gantiPassword.passwordBaru")}</label>
          <input id="password" name="password" type="password" value={dataForm.password} onChange={handleChange}
            required minLength={12} disabled={saving} autoComplete="new-password"
            aria-describedby="aturan-password-baru" className={inputClass} />
          <p id="aturan-password-baru" className="text-xs text-redup mt-1">{t("gantiPassword.aturan")}</p>
        </div>
        <div>
          <label htmlFor="password_confirmation" className={labelClass}>{t("gantiPassword.konfirmasi")}</label>
          <input id="password_confirmation" name="password_confirmation" type="password"
            value={dataForm.password_confirmation} onChange={handleChange}
            required minLength={12} disabled={saving} autoComplete="new-password" className={inputClass} />
        </div>
        <button type="submit" disabled={saving}
          className="btn btn-utama w-full">
          {saving ? t("umum.menyimpan") : t("gantiPassword.simpan")}
        </button>
      </form>
    </div>
  );
}
