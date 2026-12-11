import { LuDatabase } from "react-icons/lu";
import { useTranslation } from "react-i18next";

// action (opsional): tombol/tautan untuk langkah berikutnya, mis. "Tambah Paket"
export default function EmptyState({ text, action }) {
  const { t } = useTranslation();

  return (
    <div className="flex flex-col items-center px-6 py-12 text-center">
      <span aria-hidden="true" className="mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-utama-muda text-2xl text-utama ring-8 ring-utama-muda/40">
        <LuDatabase />
      </span>
      <p className="max-w-md text-redup">{text ?? t("umum.belumAdaData")}</p>
      {action && <div className="mt-5">{action}</div>}
    </div>
  );
}
