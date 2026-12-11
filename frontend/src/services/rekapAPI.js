import api from "./api";

// Nilai kosong tidak dikirim sebagai parameter
const terisi = (params) => Object.fromEntries(Object.entries(params).filter(([, nilai]) => nilai !== "" && nilai != null));

export const rekapAPI = {
  // Dataset terbit terbaru, distribusi sudah/belum unduh, unduhan 30 hari, pengguna aktif
  // Unduhan bertanda anomali (FR-161). params: { jenis, divisi_id, user_id, page }
  async anomali(params = {}) {
    const response = await api.get("/api/rekap/anomali", { params: Object.fromEntries(Object.entries(params).filter(([, v]) => v !== "" && v != null)) });
    return response.data;
  },

  async ringkasan() {
    const response = await api.get("/api/rekap/ringkasan");
    return response.data;
  },

  // Dashboard Admin HR: { statistik: { dataset_terbit, divisi_berakses, contoh_divisi[], unduhan_7_hari },
  // aktivitas: [{ id, created_at, action, pelaku|null, objek: { jenis, id, label } }] } — 5 terakhir
  async beranda() {
    const response = await api.get("/api/rekap/beranda");
    return response.data;
  },

  // params: { dataset_id (default terbit terbaru), page }
  async perDivisi(params = {}) {
    const response = await api.get("/api/rekap/divisi", { params: terisi(params) });
    return response.data;
  },

  // params: { dari, sampai (YYYY-MM-DD, WIB; default 30 hari), divisi_id, page }
  async perPengguna(params = {}) {
    const response = await api.get("/api/rekap/pengguna", { params: terisi(params) });
    return response.data;
  },
};
