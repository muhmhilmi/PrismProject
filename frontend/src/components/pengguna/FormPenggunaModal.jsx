import { useState } from "react";
import { useTranslation } from "react-i18next";
import { userAPI } from "../../services/userAPI";
import { getErrorMessage } from "../../services/api";
import AlertBox from "../AlertBox";
import Modal from "../Modal";

const PERAN = ["admin_hr", "pic_divisi", "pimpinan"];

// Form tambah (user = null) atau ubah akun. Dirender hanya saat terbuka, jadi
// isi form selalu dimulai dari data user yang dipilih.
export default function FormPenggunaModal({ user, divisiAktif, isDiriSendiri, onClose, onSaved }) {
  const { t } = useTranslation();
  const modeUbah = user !== null;

  const [dataForm, setDataForm] = useState({
    name: user?.name ?? "",
    email: user?.email ?? "",
    role: user?.role ?? "",
    divisi_id: user?.divisi?.id ?? "",
    password: "",
    password_confirmation: "",
  });
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");

  const handleChange = (evt) => {
    const { name, value } = evt.target;
    // Divisi hanya untuk PIC (BR-011): kosongkan saat peran diganti ke selain PIC
    const tambahan = name === "role" && value !== "pic_divisi" ? { divisi_id: "" } : {};
    setDataForm({ ...dataForm, [name]: value, ...tambahan });
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    const payload = {
      name: dataForm.name,
      email: dataForm.email,
      role: dataForm.role,
      divisi_id: dataForm.role === "pic_divisi" ? dataForm.divisi_id : null,
      ...(modeUbah ? {} : { password: dataForm.password, password_confirmation: dataForm.password_confirmation }),
    };

    try {
      setSaving(true);
      setError("");
      if (modeUbah) {
        await userAPI.update(user.id, payload);
        onSaved(t("pengguna.berhasil.diperbarui"));
      } else {
        await userAPI.create(payload);
        onSaved(t("pengguna.berhasil.ditambahkan"));
      }
    } catch (err) {
      setError(getErrorMessage(err));
      setSaving(false);
    }
  };

  const inputClass =
    "isian";
  const labelClass = "block text-sm text-teks mb-1";

  return (
    <Modal open title={modeUbah ? t("pengguna.form.judulUbah") : t("pengguna.form.judulTambah")} onClose={onClose} busy={saving}>
      {error && <AlertBox type="error">{error}</AlertBox>}

      <form onSubmit={handleSubmit} className="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <label htmlFor="name" className={labelClass}>{t("pengguna.form.nama")}</label>
          <input id="name" name="name" value={dataForm.name} onChange={handleChange}
            required maxLength={255} disabled={saving} className={inputClass} />
        </div>
        <div>
          <label htmlFor="email" className={labelClass}>{t("pengguna.form.email")}</label>
          <input id="email" name="email" type="email" value={dataForm.email} onChange={handleChange}
            required maxLength={255} disabled={saving} autoComplete="off" className={inputClass} />
        </div>
        <div>
          <label htmlFor="role" className={labelClass}>{t("pengguna.form.peran")}</label>
          <select id="role" name="role" value={dataForm.role} onChange={handleChange}
            required disabled={saving || isDiriSendiri} aria-describedby={isDiriSendiri ? "peran-info" : undefined}
            className={inputClass}>
            <option value="">{t("pengguna.form.pilihPeran")}</option>
            {PERAN.map((peran) => <option key={peran} value={peran}>{t(`peran.${peran}`)}</option>)}
          </select>
          {isDiriSendiri && <p id="peran-info" className="text-xs text-redup mt-1">{t("pengguna.form.peranSendiri")}</p>}
        </div>
        {dataForm.role === "pic_divisi" && (
          <div>
            <label htmlFor="divisi_id" className={labelClass}>{t("pengguna.form.divisi")}</label>
            <select id="divisi_id" name="divisi_id" value={dataForm.divisi_id} onChange={handleChange}
              required disabled={saving} className={inputClass}>
              <option value="">{t("pengguna.form.pilihDivisi")}</option>
              {divisiAktif.map((divisi) => <option key={divisi.id} value={divisi.id}>{divisi.nama}</option>)}
            </select>
          </div>
        )}

        {!modeUbah && (
          <>
            <div>
              <label htmlFor="password" className={labelClass}>{t("pengguna.form.password")}</label>
              <input id="password" name="password" type="password" value={dataForm.password} onChange={handleChange}
                required minLength={12} disabled={saving} autoComplete="new-password"
                aria-describedby="aturan-password" className={inputClass} />
            </div>
            <div>
              <label htmlFor="password_confirmation" className={labelClass}>{t("pengguna.form.konfirmasi")}</label>
              <input id="password_confirmation" name="password_confirmation" type="password"
                value={dataForm.password_confirmation} onChange={handleChange}
                required minLength={12} disabled={saving} autoComplete="new-password" className={inputClass} />
            </div>
            <p id="aturan-password" className="md:col-span-2 text-xs text-redup">{t("pengguna.form.aturanPassword")}</p>
          </>
        )}

        <div className="md:col-span-2 flex justify-end gap-2 mt-2">
          <button type="button" onClick={onClose} disabled={saving}
            className="btn btn-sekunder">
            {t("umum.batal")}
          </button>
          <button type="submit" disabled={saving}
            className="btn btn-utama">
            {saving ? t("umum.menyimpan") : t("pengguna.form.simpan")}
          </button>
        </div>
      </form>
    </Modal>
  );
}
