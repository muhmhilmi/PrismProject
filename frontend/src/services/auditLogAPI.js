import api from "./api";

// Nilai kosong (termasuk daftar aksi kosong) tidak dikirim sebagai parameter
const terisi = (params) =>
  Object.fromEntries(
    Object.entries(params).filter(([, nilai]) => nilai !== "" && nilai != null && !(Array.isArray(nilai) && nilai.length === 0))
  );

export const auditLogAPI = {
  // params: { dari, sampai (YYYY-MM-DD, WIB; kosong = 7 hari terakhir), action: [], user_id, object_type, page }
  async fetchAll(params = {}) {
    const response = await api.get("/api/audit-log", { params: terisi(params) });
    return response.data;
  },

  // Isi dropdown filter: { action: [], object_type: [], user: [{ id, name, email }] }
  // Verifikasi rantai hash audit (FR-160)
  async integritas() {
    const response = await api.get("/api/audit-log/integritas");
    return response.data;
  },

  async pilihan() {
    const response = await api.get("/api/audit-log/pilihan");
    return response.data;
  },
};
