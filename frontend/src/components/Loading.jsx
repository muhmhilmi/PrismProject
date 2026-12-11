import { useTranslation } from "react-i18next";
import LogoPrism from "./LogoPrism";

export default function Loading() {
  const { t } = useTranslation();

  return (
    <div className="flex min-h-screen flex-col items-center justify-center gap-5 bg-latar">
      <span className="animate-pulse"><LogoPrism varian="teal" ukuran="lg" /></span>
      <span aria-hidden="true" className="h-1 w-40 overflow-hidden rounded-full bg-utama-muda">
        <span className="block h-full w-1/3 animate-geser rounded-full bg-utama" />
      </span>
      <p className="text-sm font-semibold text-utama">{t("umum.memuat")}</p>
    </div>
  );
}
