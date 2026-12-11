import api from "./api";

// Nilai kosong tidak dikirim sebagai parameter
const terisi = (params) => Object.fromEntries(Object.entries(params).filter(([, nilai]) => nilai !== "" && nilai != null));

export const datasetAPI = {
  // params: { status, periode_dari, periode_sampai, page } — periode berformat YYYY-MM
  async fetchAll(params = {}) {
    const response = await api.get("/api/dataset", { params: terisi(params) });
    return response.data;
  },

  // Cuplikan workbook asli hanya tersedia untuk Admin HR selama file sumber masih privat.
  async fetchPreview(id, posisiSheet = 1) {
    const response = await api.get(`/api/dataset/${id}/pratinjau`, { params: { sheet: posisiSheet } });
    return response.data;
  },

  // Metadata, pemetaan kolom, ringkasan validasi (tanpa isi baris)
  async fetchById(id) {
    const response = await api.get(`/api/dataset/${id}`);
    return response.data;
  },

  // data: { judul, periode, file }. onProgress menerima persen (0–100) selama file dikirim.
  async unggah({ judul, periode, file }, onProgress) {
    const form = new FormData();
    form.append("judul", judul);
    form.append("periode", periode);
    form.append("file", file);

    const response = await api.post("/api/dataset", form, {
      onUploadProgress: (event) => event.total && onProgress?.(Math.round((event.loaded / event.total) * 100)),
    });
    return response.data;
  },

  // keputusan: [{ lembar?, posisi, aksi: kolom_baru|alias|abaikan, nama?, klasifikasi?, tipe_data?, master_kolom_id? }]
  // keputusanLembar (v3, file banyak sheet): [{ posisi, aksi: lembar_baru|alias|abaikan, nama?, lembar_id? }]
  // File besar dijawab 202 dengan impor.status "antre"; progresnya dibaca lewat fetchById.
  async impor(id, keputusan, keputusanLembar) {
    const body = keputusanLembar ? { keputusan, keputusan_lembar: keputusanLembar } : { keputusan };
    // File kecil diimpor langsung dan bisa makan waktu ±1 menit
    const response = await api.post(`/api/dataset/${id}/impor`, body, { timeout: 130000 });
    return response.data;
  },

  // FR-111: konfirmasi temuan kualitas kritis sebelum terbit
  async konfirmasiKualitas(id, alasan) {
    const response = await api.post(`/api/dataset/${id}/konfirmasi-kualitas`, { alasan });
    return response.data;
  },

  async terbitkan(id) {
    const response = await api.post(`/api/dataset/${id}/terbitkan`);
    return response.data;
  },

  // Terbit → ditarik; semua hak unduh dataset ini dicabut
  async tarik(id, alasan) {
    const response = await api.post(`/api/dataset/${id}/tarik`, { alasan });
    return response.data;
  },

  async batalkan(id) {
    const response = await api.post(`/api/dataset/${id}/batalkan`);
    return response.data;
  },
};
