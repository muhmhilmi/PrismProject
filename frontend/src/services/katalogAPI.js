import api from "./api";

// Katalog Data Divisi untuk PIC (FR-150)
export const katalogAPI = {
  async fetch() {
    const response = await api.get("/api/katalog");
    return response.data;
  },
};
