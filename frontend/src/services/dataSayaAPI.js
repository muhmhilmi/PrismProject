import api from "./api";

// Nama file dari header Content-Disposition, mis. attachment; filename=PRISM_2026-10_X.xlsx
export const namaFileDari = (header, cadangan = "PRISM.xlsx") => {
  const cocok = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(header ?? "");
  return cocok ? decodeURIComponent(cocok[1]) : cadangan;
};

// Simpan blob sebagai file lewat tautan sementara (tidak ada URL file statis di server)
const simpanFile = (blob, namaFile) => {
  const url = URL.createObjectURL(blob);
  const tautan = document.createElement("a");
  tautan.href = url;
  tautan.download = namaFile;
  document.body.appendChild(tautan);
  tautan.click();
  tautan.remove();
  URL.revokeObjectURL(url);
};

export const dataSayaAPI = {
  // riwayat = true: termasuk yang sudah tidak aktif 90 hari terakhir
  async fetchAll(riwayat = false) {
    const response = await api.get("/api/data-saya", { params: riwayat ? { riwayat: 1 } : {} });
    return response.data;
  },

  // Kolom yang akan diunduh & kolom paket yang tidak ada di file
  async fetchById(id) {
    const response = await api.get(`/api/data-saya/${id}`);
    return response.data;
  },

  // Jumlah baris untuk filter pilihan PIC (FR-151)
  async pratinjau(id, filter) {
    const response = await api.post(`/api/data-saya/${id}/pratinjau`, { filter });
    return response.data;
  },

  // Nilai unik kolom yang boleh disaring
  async nilai(id, kode) {
    const response = await api.get(`/api/data-saya/${id}/nilai/${encodeURIComponent(kode)}`);
    return response.data.nilai;
  },

  // Ringkasan jumlah per kelompok (FR-153). data: { dimensi: [kode], filter }
  async agregasi(id, data) {
    const response = await api.post(`/api/data-saya/${id}/agregasi`, data);
    return response.data;
  },

  // data: { pernyataan_template_id, setuju, tujuan_penggunaan, bahasa, kolom?, filter? }. Mengembalikan nama file.
  async unduh(id, data) {
    let response;
    try {
      response = await api.post(`/api/data-saya/${id}/unduh`, data, { responseType: "blob" });
    } catch (err) {
      // Dengan responseType blob, body error (JSON berisi message & code) juga berupa Blob
      if (err.response?.data instanceof Blob) {
        try {
          err.response.data = JSON.parse(await err.response.data.text());
        } catch {
          // Bukan JSON; getErrorDetail memakai pesan cadangan
        }
      }
      throw err;
    }
    const namaFile = namaFileDari(response.headers["content-disposition"]);
    simpanFile(response.data, namaFile);
    return namaFile;
  },
};
