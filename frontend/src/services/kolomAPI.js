import api from "./api";

export const kolomAPI = {
  // Semua kolom (≤ 300) beserta aliasnya, urut posisi di file
  async fetchAll() {
    const response = await api.get("/api/kolom");
    return response.data;
  },

  // Nilai unik kolom dapat-difilter di dataset terbit terbaru + kamus sinonim (editor filter, FR-131)
  async nilai(id, datasetId = null) {
    const response = await api.get(`/api/kolom/${id}/nilai`, { params: datasetId ? { dataset_id: datasetId } : {} });
    return { nilai: response.data.nilai, sinonim: response.data.sinonim ?? [] };
  },

  async create(data) {
    const response = await api.post("/api/kolom", data);
    return response.data;
  },

  async update(id, data) {
    const response = await api.put(`/api/kolom/${id}`, data);
    return response.data;
  },

  async setStatus(id, isActive) {
    const response = await api.patch(`/api/kolom/${id}/status`, { is_active: isActive });
    return response.data;
  },

  async tambahAlias(id, nama) {
    const response = await api.post(`/api/kolom/${id}/alias`, { nama });
    return response.data;
  },

  async hapusAlias(id, aliasId) {
    await api.delete(`/api/kolom/${id}/alias/${aliasId}`);
  },
};
