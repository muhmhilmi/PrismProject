import api from "./api";

// Nilai kosong tidak dikirim sebagai parameter
const terisi = (params) => Object.fromEntries(Object.entries(params).filter(([, nilai]) => nilai !== "" && nilai != null));

export const unduhanAPI = {
  // params: { dari, sampai (YYYY-MM-DD, WIB), divisi_id, user_id, dataset_id, page }
  async fetchAll(params = {}) {
    const response = await api.get("/api/unduhan", { params: terisi(params) });
    return response.data;
  },

  // + kolom diunduh, file, dan teks pernyataan yang disetujui
  async fetchById(id) {
    const response = await api.get(`/api/unduhan/${id}`);
    return response.data;
  },
};
