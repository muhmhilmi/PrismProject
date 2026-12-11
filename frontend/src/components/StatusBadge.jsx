import { useTranslation } from "react-i18next";

// Warna per status. Label selalu berupa teks, jadi status tidak hanya dibedakan warna.
// Status lain ditambahkan saat fiturnya dibuat.
const SUKSES = "bg-sukses-muda text-sukses";
const NETRAL = "bg-netral-muda text-netral";
const PERINGATAN = "bg-peringatan-muda text-peringatan";
const BAHAYA = "bg-bahaya-muda text-bahaya";

const warna = {
  aktif: SUKSES,
  nonaktif: NETRAL,
  // Dataset (PRD 13.1)
  draft: PERINGATAN,
  siap: "bg-info-muda text-info",
  terbit: SUKSES,
  dibatalkan: NETRAL,
  ditarik: BAHAYA,
  // Pemberian akses & distribusi
  dicabut: BAHAYA,
  selesai: NETRAL,
  kedaluwarsa: PERINGATAN,
};

export default function StatusBadge({ status }) {
  const { t } = useTranslation();

  return (
    <span className={`lencana ${warna[status] ?? warna.nonaktif}`}>
      <span aria-hidden="true" className="h-1.5 w-1.5 rounded-full bg-current" />
      {t(`status.${status}`)}
    </span>
  );
}
