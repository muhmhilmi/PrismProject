import { Link } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { LuArrowLeft } from "react-icons/lu";

export default function ErrorPage({ code, description }) {
  const { t } = useTranslation();

  return (
    <div className="flex flex-col items-center justify-center px-6 py-24 text-center animate-muncul">
      <h1 className="bg-gradient-to-br from-utama to-cyan bg-clip-text text-8xl font-extrabold tracking-tight text-transparent">{code}</h1>
      <p className="mt-4 max-w-md text-redup">{description}</p>
      <Link to="/" className="btn btn-sekunder mt-8">
        <LuArrowLeft aria-hidden="true" />
        {t("umum.kembaliKeBeranda")}
      </Link>
    </div>
  );
}
