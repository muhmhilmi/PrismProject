import api from "./api";

const terisi = (params) => Object.fromEntries(Object.entries(params).filter(([, nilai]) => nilai !== "" && nilai != null));

// Permintaan data PIC → keputusan Admin HR (FR-120…FR-125)
export const permintaanAPI = {
  // params: { status, jenis, divisi_id, page }
  async fetchAll(params = {}) {
    const response = await api.get("/api/permintaan", { params: terisi(params) });
    return response.data;
  },

  // Admin & Pimpinan: termasuk saran pencocokan, rancangan keputusan, dan jumlah baris rancangan
  async fetchById(id) {
    const response = await api.get(`/api/permintaan/${id}`);
    return response.data;
  },

  // data: { jenis, kebutuhan, kriteria: [teks], data_diminta: [teks], mode, dataset_id, distribusi_id, pemberian_akses_id, tujuan }
  async create(data) {
    const response = await api.post("/api/permintaan", data);
    return response.data;
  },

  async batalkan(id) {
    const response = await api.post(`/api/permintaan/${id}/batalkan`);
    return response.data;
  },

  async pratinjau(id, filterBaris) {
    const response = await api.post(`/api/permintaan/${id}/pratinjau`, { filter_baris: filterBaris });
    return response.data;
  },

  // data: { kolom_ids, samarkan_ids, filter_baris, mode, dataset_id, catatan }
  async setujui(id, data) {
    const response = await api.post(`/api/permintaan/${id}/setujui`, data);
    return response.data;
  },

  async tolak(id, alasan) {
    const response = await api.post(`/api/permintaan/${id}/tolak`, { alasan });
    return response.data;
  },
};
