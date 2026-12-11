import api from "./api";

export const userAPI = {
  // params: { q, role, divisi_id, status, page } — nilai kosong tidak dikirim
  async fetchAll(params = {}) {
    const terisi = Object.fromEntries(Object.entries(params).filter(([, nilai]) => nilai !== "" && nilai != null));
    const response = await api.get("/api/users", { params: terisi });
    return response.data;
  },

  async create(data) {
    const response = await api.post("/api/users", data);
    return response.data;
  },

  async update(id, data) {
    const response = await api.put(`/api/users/${id}`, data);
    return response.data;
  },

  async setStatus(id, isActive) {
    const response = await api.patch(`/api/users/${id}/status`, { is_active: isActive });
    return response.data;
  },

  async resetPassword(id, data) {
    await api.post(`/api/users/${id}/reset-password`, data);
  },
};
