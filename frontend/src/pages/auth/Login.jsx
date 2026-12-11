import { useState } from "react";
import { useNavigate } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { LuArrowRight, LuEye, LuEyeOff, LuInfo, LuLock, LuUserCheck } from "react-icons/lu";
import { authAPI } from "../../services/authAPI";
import { getErrorMessage } from "../../services/api";
import AlertBox from "../../components/AlertBox";

export default function Login() {
  const navigate = useNavigate();
  const { t } = useTranslation();
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [dataForm, setDataForm] = useState({ email: "", password: "" });
  const [lihatPassword, setLihatPassword] = useState(false);
  const [capsLock, setCapsLock] = useState(false);

  const handleChange = (evt) => {
    const { name, value } = evt.target;
    setDataForm({ ...dataForm, [name]: value });
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    try {
      setLoading(true);
      setError("");
      await authAPI.login(dataForm);
      navigate("/");
    } catch (err) {
      setError(
        err.response?.status === 429
          ? t("login.terlaluBanyak")
          : getErrorMessage(err)
      );
    } finally {
      setLoading(false);
    }
  };

  const ikonClass = "pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-redup";

  return (
    <section className="kartu kartu-angkat p-6 sm:p-8" aria-labelledby="judul-login">
      <p className="text-xs font-bold uppercase tracking-wider text-cyan">{t("login.label")}</p>
      <h2 id="judul-login" className="mt-1 text-3xl font-extrabold">{t("login.judul")}</h2>
      <p className="mt-2 text-redup">{t("login.petunjuk")}</p>

      <div className="mt-6">{error && <AlertBox type="error">{error}</AlertBox>}</div>

      <form onSubmit={handleSubmit} className="space-y-5">
        <div>
          <label htmlFor="email" className="block text-sm font-semibold text-tinta mb-1.5">{t("login.email")}</label>
          <div className="relative">
            <LuUserCheck aria-hidden="true" className={ikonClass} />
            <input id="email" type="email" name="email" value={dataForm.email} onChange={handleChange}
              disabled={loading} required autoComplete="username" placeholder={t("login.contohEmail")} className="isian pl-10" />
          </div>
        </div>
        <div>
          <label htmlFor="password" className="block text-sm font-semibold text-tinta mb-1.5">{t("login.password")}</label>
          <div className="relative">
            <LuLock aria-hidden="true" className={ikonClass} />
            <input id="password" type={lihatPassword ? "text" : "password"} name="password" value={dataForm.password} onChange={handleChange}
              onKeyUp={(e) => setCapsLock(e.getModifierState?.("CapsLock") ?? false)}
              disabled={loading} required autoComplete="current-password" aria-describedby="password-capslock" className="isian pl-10 pr-12" />
            <button type="button" onClick={() => setLihatPassword((v) => !v)} aria-pressed={lihatPassword}
              aria-label={t("login.tampilkanPassword")}
              className="absolute right-2 top-1/2 -translate-y-1/2 rounded-lg p-2 text-redup hover:text-utama focus-visible:outline-2 focus-visible:outline-cyan">
              {lihatPassword ? <LuEyeOff aria-hidden="true" /> : <LuEye aria-hidden="true" />}
            </button>
          </div>
          <p id="password-capslock" aria-live="polite" className="mt-1 min-h-4 text-xs font-semibold text-peringatan">
            {capsLock && t("login.capsLock")}
          </p>
        </div>

        {/* Informasi, bukan persetujuan: pencatatan audit berlaku untuk semua pengguna */}
        <p className="flex items-start gap-2 rounded-isian bg-utama-muda px-4 py-3 text-sm text-tinta">
          <LuInfo aria-hidden="true" className="mt-0.5 shrink-0 text-utama" />
          {t("login.info")}
        </p>

        <button type="submit" disabled={loading}
          className="btn btn-utama mx-auto flex w-full max-w-md py-3">
          {loading ? t("umum.mohonTunggu") : t("login.masuk")}
          {!loading && <LuArrowRight aria-hidden="true" />}
        </button>
      </form>

      <div className="mt-8 flex items-center gap-3 text-xs font-semibold uppercase tracking-widest text-redup" aria-hidden="true">
        <span className="h-px flex-1 bg-garis" />
        {t("login.bantuan")}
        <span className="h-px flex-1 bg-garis" />
      </div>
      <p className="mt-3 text-center text-sm text-redup">{t("login.lupaPassword")}</p>
    </section>
  );
}
