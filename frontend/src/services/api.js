import axios from "axios";
import i18n from "../i18n";

const api = axios.create({
  // Kosong saat memakai Vercel rewrites (same-origin proxy). Isi VITE_API_BASE_URL
  // hanya jika memakai custom API domain dan konfigurasi Sanctum/CORS lintas subdomain.
  baseURL: import.meta.env.VITE_API_BASE_URL?.trim() || undefined,
  headers: { Accept: "application/json" },
  withCredentials: true,
  withXSRFToken: true,
});

// Backend memakai header ini untuk memilih bahasa pesan validasi & error
api.interceptors.request.use((config) => {
  config.headers["Accept-Language"] = i18n.language;
  return config;
});

// Error dari unduhan file (responseType "blob") berisi JSON di dalam Blob.
// Ubah dulu ke objek supaya bisa dibaca seperti error API lainnya.
const bacaErrorBlob = async (error) => {
  const data = error.response?.data;
  if (data instanceof Blob && data.type.includes("application/json")) {
    try {
      error.response.data = JSON.parse(await data.text());
    } catch {
      // Bukan JSON yang valid; biarkan apa adanya
    }
  }
};

// Pindah halaman penuh (memuat ulang aplikasi). Dibuat sebagai objek agar
// bisa diamati di test, karena jsdom tidak mendukung pindah halaman.
export const navigasi = {
  ke(path) {
    window.location.href = path;
  },
};

const arahkanKe = (path) => {
  if (window.location.pathname !== path) {
    navigasi.ke(path);
  }
};

api.interceptors.response.use(
  (response) => response,
  async (error) => {
    await bacaErrorBlob(error);
    const status = error.response?.status;

    // 401 = belum/tidak lagi login, 419 = sesi atau token CSRF kedaluwarsa
    if (status === 401 || status === 419) {
      arahkanKe("/login");
    }

    // Akun baru/hasil reset wajib ganti password dulu (BR-015)
    if (status === 403 && error.response.data?.code === "PASSWORD_HARUS_DIGANTI") {
      arahkanKe("/ganti-password");
    }

    return Promise.reject(error);
  }
);

// Status yang pesannya lebih jelas dari teks bawaan server/Nginx (key terjemahan)
const pesanStatus = {
  413: "error.fileTerlaluBesar",
  419: "error.sesiBerakhir",
  429: "error.terlaluBanyak",
};

// Body error biasanya objek JSON. Bila berupa teks (JSON tidak terbaca axios, mis. ada
// output lain sebelum JSON), ambil objek JSON di dalamnya bila ada.
const bacaData = (data) => {
  if (data && typeof data === "object" && !(data instanceof Blob)) return data;
  if (typeof data === "string") {
    const awal = data.indexOf("{");
    const akhir = data.lastIndexOf("}");
    if (awal !== -1 && akhir > awal) {
      try {
        return JSON.parse(data.slice(awal, akhir + 1));
      } catch {
        // Bukan JSON; pakai pesan cadangan
      }
    }
  }
  return {};
};

// Rincian error API dalam bahasa aktif: { pesan, code, rincian[], data }.
// - pesan: pesan utama dari backend; tidak pernah pesan mentah axios ("Request failed ...")
// - code: kode error domain (BusinessRuleException), mis. HEADER_DUPLIKAT; null bila tidak ada
// - rincian: isi "errors" untuk error berkode (mis. errors.file daftar header duplikat)
export const getErrorDetail = (err) => {
  const response = err.response;
  if (!response) {
    return { pesan: i18n.t("error.jaringan"), code: null, rincian: [], data: {} };
  }

  const data = bacaData(response.data);
  const code = typeof data.code === "string" ? data.code : null;
  const errors = data.errors && typeof data.errors === "object" ? Object.values(data.errors).flat().map(String) : [];

  // Validasi isian biasa (tanpa kode): pesan per field sudah cukup jelas
  if (response.status === 422 && !code && errors.length > 0) {
    return { pesan: errors.join(" "), code, rincian: [], data };
  }

  let pesan;
  if (pesanStatus[response.status]) {
    pesan = i18n.t(pesanStatus[response.status]);
  } else if (typeof data.message === "string" && data.message !== "") {
    // Pesan backend sudah sesuai bahasa aktif, termasuk error berkode (BusinessRuleException)
    pesan = data.message;
  } else if (code) {
    pesan = i18n.t("error.ditolakKode", { code });
  } else if (response.status >= 500) {
    pesan = i18n.t("error.server");
  } else {
    pesan = i18n.t("error.ditolakStatus", { status: response.status });
  }

  return { pesan, code, rincian: errors, data };
};

// Error API sebagai satu kalimat siap tampil, dalam bahasa aktif
export const getErrorMessage = (err) => {
  const { pesan, rincian } = getErrorDetail(err);
  return [pesan, ...rincian].join(" ");
};

export default api;
