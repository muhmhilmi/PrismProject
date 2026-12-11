import api from "./api";

// Kamus istilah penafsir permintaan (FR-122)
export const kamusAPI = {
  async fetchAll(params = {}) {
    const response = await api.get("/api/kamus", { params });
    return response.data;
  },

  // data: { frasa, ganti } atau { frasa, master_kolom_id, nilai }
  async create(data) {
    const response = await api.post("/api/kamus", data);
    return response.data;
  },

  async hapus(id) {
    await api.delete(`/api/kamus/${id}`);
  },
};
