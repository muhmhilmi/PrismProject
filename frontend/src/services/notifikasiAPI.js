import api from "./api";

// Notifikasi in-app (FR-140). Tidak ada email.
export const notifikasiAPI = {
  async fetchAll(params = {}) {
    const response = await api.get("/api/notifikasi", { params });
    return response.data;
  },

  async baca(id) {
    await api.post(`/api/notifikasi/${id}/baca`);
  },

  async bacaSemua() {
    const response = await api.post("/api/notifikasi/baca-semua");
    return response.data;
  },
};
