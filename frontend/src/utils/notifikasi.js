import { formatWaktu } from "./format";

// Teks satu notifikasi disusun dari jenis + data, mengikuti bahasa UI (FR-140)
export const teksNotifikasi = (n, t, bahasa) => {
  const d = n.data ?? {};
  return t(`notifikasi.jenis.${n.jenis}`, {
    ...d,
    jenisPermintaan: d.jenis ? t(`permintaan.jenis.${d.jenis}`) : "",
    anomali: (d.anomali ?? []).map((a) => t(`anomali.jenis.${a}`)).join(", "),
    berlaku: d.berlaku_sampai ? formatWaktu(d.berlaku_sampai, bahasa) : "",
    defaultValue: n.jenis,
  });
};
