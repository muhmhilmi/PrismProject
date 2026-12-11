import { useTranslation } from "react-i18next";

// Isi permintaan dengan kata-kata PIC sendiri: data yang dibutuhkan & kriteria pegawai (v4)
export default function RingkasanPermintaan({ permintaan: p, className = "text-xs text-redup" }) {
  const { t } = useTranslation();
  const baris = [
    [t("permintaan.dataDiminta"), p.data_diminta ?? []],
    [t("permintaan.kriteria"), p.kriteria ?? []],
  ].filter(([, isi]) => isi.length > 0);
  if (baris.length === 0) return null;

  return (
    <dl className={`space-y-0.5 ${className}`}>
      {baris.map(([judul, isi]) => (
        <div key={judul}>
          <dt className="inline font-semibold">{judul}: </dt>
          <dd className="inline">{isi.join(" · ")}</dd>
        </div>
      ))}
    </dl>
  );
}
