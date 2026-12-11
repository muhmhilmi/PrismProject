// Keputusan header & sheet sebelum impor (FR-041; v3 banyak sheet). Dipakai Tahap 2 unggah.

export const keputusanAwal = (header) => ({
  aksi: "", nama: header.header_asli.trim(), klasifikasi: "sensitif", tipe_data: "teks", kategori: "lainnya", master_kolom_id: "",
});

export const kolomLengkap = (k) =>
  k.aksi === "abaikan" || (k.aksi === "kolom_baru" && k.nama.trim() !== "") || (k.aksi === "alias" && k.master_kolom_id !== "");

// Untuk API-043: hanya field yang relevan dengan aksi; "lembar" = posisi sheet (file banyak sheet)
export const kolomKeApi = (posisi, k, lembar = null) => {
  const dasar = lembar === null ? { posisi } : { lembar, posisi };
  if (k.aksi === "kolom_baru") return { ...dasar, aksi: k.aksi, nama: k.nama.trim(), klasifikasi: k.klasifikasi, tipe_data: k.tipe_data, kategori: k.kategori };
  if (k.aksi === "alias") return { ...dasar, aksi: k.aksi, master_kolom_id: Number(k.master_kolom_id) };
  return { ...dasar, aksi: k.aksi };
};

export const sheetAwal = (sheet) => ({ aksi: "", nama: sheet.nama_sheet.trim(), lembar_id: "" });

export const sheetLengkap = (k) =>
  k.aksi === "abaikan" || (k.aksi === "lembar_baru" && k.nama.trim() !== "") || (k.aksi === "alias" && k.lembar_id !== "");

export const sheetKeApi = (posisi, k) => {
  if (k.aksi === "lembar_baru") return { posisi, aksi: k.aksi, nama: k.nama.trim() };
  if (k.aksi === "alias") return { posisi, aksi: k.aksi, lembar_id: Number(k.lembar_id) };
  return { posisi, aksi: k.aksi };
};

// Impor latar sedang berjalan (v3)
export const imporBerjalan = (dataset) => ["antre", "berjalan"].includes(dataset?.impor?.status);

// v5: tampilan per sheet dipakai untuk file banyak sheet, dan file satu sheet yang bukan data pokok
// yang dikenali (mis. file LHKPN saja, atau nama sheet yang belum dikenal)
export const perluPerSheet = (dataset) => {
  const lembar = dataset.lembar ?? [];
  if (lembar.length > 1) return true;
  return lembar.length === 1 && !(lembar[0].status_pemetaan === "dikenal" && lembar[0].lembar?.is_utama);
};
