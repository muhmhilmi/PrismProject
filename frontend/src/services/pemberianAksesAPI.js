import api from "./api";

// Nilai kosong tidak dikirim sebagai parameter
const terisi = (params) => Object.fromEntries(Object.entries(params).filter(([, nilai]) => nilai !== "" && nilai != null));

export const pemberianAksesAPI = {
  // params: { divisi_id, mode, status, page }
  async fetchAll(params = {}) {
    const response = await api.get("/api/pemberian-akses", { params: terisi(params) });
    return response.data;
  },

  async fetchById(id) {
    const response = await api.get(`/api/pemberian-akses/${id}`);
    return response.data;
  },

  // Hanya berlaku pada unduhan berikutnya divisi ini. data: { kolom_ids: [], catatan }
  async ubahKolom(id, data) {
    const response = await api.put(`/api/pemberian-akses/${id}/kolom`, data);
    return response.data;
  },

  // Setiap divisi mendapat salinan paket. data: { kolom_ids: [], divisi_ids: [], mode: recurring|sekali, dataset_id, catatan }
  async create(data) {
    const response = await api.post("/api/pemberian-akses", data);
    return response.data;
  },

  // Isi paket kolom satu akses divisi
  async fetchKolom(id) {
    const response = await api.get(`/api/pemberian-akses/${id}/kolom`);
    return response.data;
  },

  // Membuat akses baru dengan salinan paket; baris lama tetap tercatat
  async aktifkanKembali(id, alasan) {
    const response = await api.post(`/api/pemberian-akses/${id}/aktifkan-kembali`, { alasan });
    return response.data;
  },

  async cabut(id, alasan) {
    const response = await api.post(`/api/pemberian-akses/${id}/cabut`, { alasan });
    return response.data;
  },

  // Dampak perubahan paket sebelum disimpan (FR-162). data: { kolom_ids, samarkan_ids, filter_baris }
  async pratinjauUbah(id, data) {
    const response = await api.post(`/api/pemberian-akses/${id}/kolom/pratinjau`, data);
    return response.data;
  },

  // Jumlah baris yang lolos filter pada dataset terbit terbaru (atau dataset_id)
  async pratinjauFilter(filterBaris, datasetId = null) {
    const response = await api.post("/api/pemberian-akses/pratinjau-filter", { filter_baris: filterBaris, dataset_id: datasetId });
    return response.data;
  },

  // Hak unduh per divisi. params: { dataset_id, divisi_id, status_efektif, page }
  async fetchDistribusi(params = {}) {
    const response = await api.get("/api/distribusi", { params: terisi(params) });
    return response.data;
  },
};
