import api from "./api";

export const pernyataanAPI = {
  // Versi aktif yang harus disetujui sebelum mengunduh
  async aktif() {
    const response = await api.get("/api/pernyataan/aktif");
    return response.data;
  },

  // Semua versi, terbaru dulu (Admin HR & Pimpinan)
  async fetchAll() {
    const response = await api.get("/api/pernyataan-template");
    return response.data;
  },

  // Versi baru langsung aktif; versi lama dinonaktifkan. Tidak ada ubah/hapus.
  async create(data) {
    const response = await api.post("/api/pernyataan-template", data);
    return response.data;
  },
};
