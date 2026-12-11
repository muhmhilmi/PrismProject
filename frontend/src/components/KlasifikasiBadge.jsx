import { useTranslation } from "react-i18next";

// Tingkat sensitivitas kolom (BR-025). Selalu berupa teks, jadi tidak hanya
// dibedakan lewat warna. Nilai klasifikasi tetap umum/pribadi/sensitif; yang tampil label
// Rendah/Sedang/Tinggi (locale). jumlah (opsional) untuk ringkasan, mis. "15 Rendah".
// Penanda batang (1/2/3) memberi petunjuk tingkat tanpa bergantung pada warna.
const gaya = {
  umum: { kelas: "bg-netral-muda text-netral", tingkat: 1 },
  pribadi: { kelas: "bg-peringatan-muda text-peringatan", tingkat: 2 },
  sensitif: { kelas: "bg-bahaya-muda text-bahaya", tingkat: 3 },
};

export default function KlasifikasiBadge({ klasifikasi, jumlah }) {
  const { t } = useTranslation();
  const { kelas, tingkat } = gaya[klasifikasi] ?? gaya.sensitif;

  return (
    <span className={`lencana ${kelas}`}>
      <span aria-hidden="true" className="inline-flex items-end gap-px">
        {["h-1.5", "h-2", "h-2.5"].map((tinggi, i) => (
          <span key={tinggi} className={`w-[3px] rounded-sm bg-current ${tinggi} ${i < tingkat ? "" : "opacity-25"}`} />
        ))}
      </span>
      {jumlah !== undefined && `${jumlah} `}
      {t(`klasifikasi.${klasifikasi}`)}
    </span>
  );
}
