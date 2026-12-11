import api from "./api";

// Template unduh milik PIC (FR-152): kolom & filter yang sering dipakai
export const templateUnduhAPI = {
  async fetchAll() {
    const response = await api.get("/api/template-unduh");
    return response.data;
  },

  async simpan(data) {
    const response = await api.post("/api/template-unduh", data);
    return response.data;
  },

  async hapus(id) {
    await api.delete(`/api/template-unduh/${id}`);
  },
};
