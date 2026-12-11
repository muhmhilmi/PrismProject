// Kunci localStorage: panduan "Mulai dari sini" disembunyikan untuk peran ini
export const kunciPanduan = (peran) => `prism.panduanTersembunyi.${peran}`;

// Tujuan tombol pada langkah panduan per peran (urutan sama dengan beranda.panduan.<peran> di terjemahan)
export const TAUTAN_PANDUAN = {
  "pic_divisi": [
    "/data-saya",
    null,
    null,
    "/permintaan-saya?baru=1"
  ],
  "admin_hr": [
    "/dataset/unggah",
    "/dataset",
    "/pemberian-akses",
    "/permintaan"
  ],
  "pimpinan": [
    "/rekap",
    "/anomali",
    "/audit-log"
  ]
};
