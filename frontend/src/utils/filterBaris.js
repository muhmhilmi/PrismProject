// Buang syarat yang belum lengkap & kelompok kosong; null = semua baris (bentuk sama dengan server)
export const filterLengkap = (filter) => {
  const atau = (filter?.atau ?? [])
    .map((k) => ({ label: k.label || null, dan: k.dan.filter((s) => s.kolom && s.nilai.length > 0) }))
    .filter((k) => k.dan.length > 0);
  return atau.length ? { atau } : null;
};
