import api from "./api";

// Jenis data (v3): satu sheet di file bulanan = satu jenis data, dikenali dari nama sheet
export const lembarAPI = {
  async fetchAll() {
    const response = await api.get("/api/lembar");
    return response.data.data;
  },

  async update(id, data) {
    const response = await api.put(`/api/lembar/${id}`, data);
    return response.data;
  },

  async setStatus(id, isActive) {
    const response = await api.patch(`/api/lembar/${id}/status`, { is_active: isActive });
    return response.data;
  },

  // Kolom NIP jenis data ini (null = tanpa NIP)
  async setKunci(id, masterKolomId) {
    const response = await api.patch(`/api/lembar/${id}/kunci`, { master_kolom_id: masterKolomId });
    return response.data;
  },

  async addAlias(id, nama) {
    const response = await api.post(`/api/lembar/${id}/alias`, { nama });
    return response.data;
  },

  async removeAlias(id, aliasId) {
    await api.delete(`/api/lembar/${id}/alias/${aliasId}`);
  },
};
