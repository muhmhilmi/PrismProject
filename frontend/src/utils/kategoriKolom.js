// Kategori Master Kolom, urut seperti tampil di form. Nilainya sama dengan MasterKolom::KATEGORI di backend.
export const KATEGORI_KOLOM = [
  "alamat_kontak",
  "data_pribadi",
  "data_tambahan",
  "disiplin",
  "identitas_organisasi",
  "jenjang_posisi",
  "metadata",
  "payroll",
  "riwayat_kepegawaian",
  "struktur_organisasi",
  "lainnya",
];

// Warna titik tingkat sensitivitas: hijau Rendah, oranye Sedang, merah Tinggi
export const WARNA_TITIK = { umum: "bg-emerald-600", pribadi: "bg-orange-500", sensitif: "bg-red-600" };

// Kategori tanpa isi tidak ikut, sehingga "Lainnya" hanya tampil bila ada kolomnya
export const kelompokkanKolom = (kolom) =>
  KATEGORI_KOLOM.map((kategori) => ({ kategori, kolom: kolom.filter((k) => k.kategori === kategori) })).filter((g) => g.kolom.length > 0);

// v3: kolom dari beberapa jenis data (sheet). Hasil [{ lembar: nama | null, kolom }]; satu kelompok
// tanpa nama bila semua kolom dari satu jenis data. `lembar` boleh string (nama) atau objek { nama }.
export const kelompokLembar = (kolom) => {
  const nama = (k) => (typeof k.lembar === "string" ? k.lembar : k.lembar?.nama) ?? "";
  const peta = new Map();
  kolom.forEach((k) => peta.set(nama(k), [...(peta.get(nama(k)) ?? []), k]));
  return peta.size <= 1 ? [{ lembar: null, kolom }] : [...peta].map(([lembar, isi]) => ({ lembar, kolom: isi }));
};
