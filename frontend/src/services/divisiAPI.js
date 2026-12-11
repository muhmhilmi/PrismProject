import api from "./api";

export const divisiAPI = {
  async fetchAll() {
    const response = await api.get("/api/divisi");
    return response.data;
  },

  async create(data) {
    const response = await api.post("/api/divisi", data);
    return response.data;
  },

  async update(id, data) {
    const response = await api.put(`/api/divisi/${id}`, data);
    return response.data;
  },

  async setStatus(id, isActive) {
    const response = await api.patch(`/api/divisi/${id}/status`, { is_active: isActive });
    return response.data;
  },

  async fetchRiwayat(id) {
    const response = await api.get(`/api/divisi/${id}/riwayat`);
    return response.data;
  },
};