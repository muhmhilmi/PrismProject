const lokal = (bahasa) => (bahasa === "en" ? "en-GB" : "id-ID");

// Waktu dari API (UTC) ditampilkan dalam WIB, format mengikuti bahasa (NFR-L03)
export const formatWaktu = (iso, bahasa) =>
  new Date(iso).toLocaleString(lokal(bahasa), {
    timeZone: "Asia/Jakarta",
    dateStyle: "medium",
    timeStyle: "short",
  });

// Periode dataset "2026-10" → "Oktober 2026" / "October 2026"
export const formatPeriode = (periode, bahasa) => {
  const [tahun, bulan] = periode.split("-").map(Number);
  return new Date(Date.UTC(tahun, bulan - 1, 1)).toLocaleDateString(lokal(bahasa), {
    month: "long",
    year: "numeric",
    timeZone: "UTC",
  });
};

// Ukuran file dalam byte → "2,7 MB" / "2.7 MB"
export const formatUkuran = (byte, bahasa) => {
  const angka = (n, digit) => new Intl.NumberFormat(lokal(bahasa), { maximumFractionDigits: digit }).format(n);
  if (byte < 1024 * 1024) return `${angka(byte / 1024, 0)} KB`;
  return `${angka(byte / (1024 * 1024), 1)} MB`;
};

export const formatAngka = (n, bahasa) => new Intl.NumberFormat(lokal(bahasa)).format(n);

// Sisa masa berlaku sampai `iso`: { hari, jam, menit, habis }. Teksnya disusun komponen lewat t().
// Teks sisa waktu ("Sisa 4 hari 19 jam") dari hasil sisaWaktu()
export const teksSisa = (t, sisa) => {
  if (sisa.hari > 0) return t("dataSaya.sisaHari", { hari: sisa.hari, jam: sisa.jam });
  if (sisa.jam > 0) return t("dataSaya.sisaJam", { jam: sisa.jam, menit: sisa.menit });
  return t("dataSaya.sisaMenit", { menit: Math.max(sisa.menit, 1) });
};

export const sisaWaktu = (iso, sekarang = Date.now()) => {
  const selisih = new Date(iso).getTime() - sekarang;
  if (selisih <= 0) return { hari: 0, jam: 0, menit: 0, habis: true };

  const menitTotal = Math.floor(selisih / 60000);
  return {
    hari: Math.floor(menitTotal / 1440),
    jam: Math.floor((menitTotal % 1440) / 60),
    menit: menitTotal % 60,
    habis: false,
  };
};

// Waktu relatif dari `iso` terhadap `sekarang`: "10 menit lalu" / "10 minutes ago". Lebih dari
// 7 hari → tanggal & jam biasa. `sekarang` dikirim pemanggil (tidak membaca jam saat render).
export const waktuRelatif = (iso, bahasa, sekarang) => {
  const detik = Math.round((new Date(iso).getTime() - sekarang) / 1000);
  const rtf = new Intl.RelativeTimeFormat(lokal(bahasa), { numeric: "auto" });
  const mutlak = Math.abs(detik);
  if (mutlak < 60) return rtf.format(0, "second");
  if (mutlak < 3600) return rtf.format(Math.round(detik / 60), "minute");
  if (mutlak < 86400) return rtf.format(Math.round(detik / 3600), "hour");
  if (mutlak < 7 * 86400) return rtf.format(Math.round(detik / 86400), "day");
  return formatWaktu(iso, bahasa);
};
