import { useTranslation } from "react-i18next";
import AlertBox from "./AlertBox";

// Menampilkan hasil getErrorDetail(): pesan utama, rincian (mis. daftar header
// duplikat dari errors.file), dan kode error dari server agar mudah dilaporkan.
// children: tambahan setelah pesan, mis. tautan ke dataset terkait.
export default function PesanError({ error, children }) {
  const { t } = useTranslation();

  return (
    <AlertBox type="error">
      <p>{error.pesan}</p>
      {error.rincian?.length > 0 && (
        <ul className="list-disc list-inside mt-1">
          {error.rincian.map((r) => <li key={r}>{r}</li>)}
        </ul>
      )}
      {children}
      {error.code && <p className="text-xs mt-1 opacity-75">{t("error.kode", { code: error.code })}</p>}
    </AlertBox>
  );
}
