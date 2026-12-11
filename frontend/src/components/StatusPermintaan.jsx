import { useTranslation } from "react-i18next";

// Status permintaan data (FR-125). Label selalu teks, tidak hanya warna.
const warna = {
  menunggu: "bg-peringatan-muda text-peringatan",
  disetujui: "bg-sukses-muda text-sukses",
  ditolak: "bg-bahaya-muda text-bahaya",
  dibatalkan: "bg-netral-muda text-netral",
};

export default function StatusPermintaan({ status }) {
  const { t } = useTranslation();

  return (
    <span className={`lencana ${warna[status] ?? warna.dibatalkan}`}>
      <span aria-hidden="true" className="h-1.5 w-1.5 rounded-full bg-current" />
      {t(`permintaan.status.${status}`)}
    </span>
  );
}
