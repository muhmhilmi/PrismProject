import { useTranslation } from "react-i18next";
import { formatAngka, formatPeriode, formatWaktu } from "../utils/format";

// Kartu angka ringkasan rekap (API-090), dipakai di halaman Rekap dan Beranda Pimpinan
export default function RingkasanRekap({ ringkasan }) {
  const { t, i18n } = useTranslation();
  const bahasa = i18n.language;
  const { dataset_terbaru: dataset, distribusi } = ringkasan;

  const kartu = [
    {
      label: t("rekap.ringkasan.datasetTerbaru"),
      nilai: dataset ? formatPeriode(dataset.periode, bahasa) : "—",
      keterangan: dataset
        ? t("rekap.ringkasan.terbitPada", { waktu: formatWaktu(dataset.diterbitkan_pada, bahasa), baris: formatAngka(dataset.jumlah_baris ?? 0, bahasa) })
        : t("rekap.kosong"),
    },
    {
      label: t("rekap.ringkasan.sudahUnduh"),
      nilai: t("rekap.ringkasan.dariTotal", { sudah: distribusi.sudah_unduh, total: distribusi.total }),
      keterangan: t("rekap.ringkasan.belumUnduh", { jumlah: distribusi.belum_unduh, aktif: distribusi.aktif }),
    },
    {
      label: t("rekap.ringkasan.unduhan30"),
      nilai: formatAngka(ringkasan.unduhan_30_hari, bahasa),
      keterangan: t("rekap.ringkasan.semuaDataset"),
    },
    {
      label: t("rekap.ringkasan.penggunaAktif"),
      nilai: formatAngka(ringkasan.pengguna_aktif, bahasa),
      keterangan: t("rekap.ringkasan.akunAktif"),
    },
  ];

  return (
    <dl className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
      {kartu.map((k) => (
        <div key={k.label} className="kartu p-5">
          <dt className="text-sm text-redup">{k.label}</dt>
          <dd className="text-2xl font-bold text-teks mt-1">{k.nilai}</dd>
          <dd className="text-xs text-redup mt-1">{k.keterangan}</dd>
        </div>
      ))}
    </dl>
  );
}
