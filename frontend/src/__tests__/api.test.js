import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { AxiosError } from "axios";
import api, { getErrorDetail, getErrorMessage, navigasi } from "../services/api";

// Ganti adapter axios agar setiap request langsung gagal dengan respons
// tertentu, sehingga interceptor diuji tanpa server.
const responsGagal = (status, data = {}) => {
  api.defaults.adapter = (config) =>
    Promise.reject(
      new AxiosError("Request failed", "ERR_BAD_RESPONSE", config, null, {
        status,
        data,
        headers: {},
        config,
      })
    );
};

const panggilApi = () => api.get("/api/apa-saja").catch((err) => err);

describe("interceptor respons", () => {
  let ke;

  beforeEach(() => {
    window.history.pushState({}, "", "/divisi");
    ke = vi.spyOn(navigasi, "ke").mockImplementation(() => {});
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it("mengarahkan ke /login saat sesi atau token CSRF kedaluwarsa (419) — TEST-008", async () => {
    responsGagal(419, { message: "CSRF token mismatch." });

    await panggilApi();

    expect(ke).toHaveBeenCalledWith("/login");
  });

  it("mengarahkan ke /login saat belum login (401)", async () => {
    responsGagal(401, { message: "Unauthenticated." });

    await panggilApi();

    expect(ke).toHaveBeenCalledWith("/login");
  });

  it("tidak memuat ulang halaman login bila sudah berada di /login", async () => {
    window.history.pushState({}, "", "/login");
    responsGagal(401);

    await panggilApi();

    expect(ke).not.toHaveBeenCalled();
  });

  it("mengarahkan ke /ganti-password bila akun wajib ganti password", async () => {
    responsGagal(403, { code: "PASSWORD_HARUS_DIGANTI", message: "Ganti password dulu." });

    await panggilApi();

    expect(ke).toHaveBeenCalledWith("/ganti-password");
  });

  it("tidak berpindah halaman untuk 403 biasa (tidak berwenang)", async () => {
    responsGagal(403, { message: "Anda tidak berwenang mengakses fitur ini." });

    const err = await panggilApi();

    expect(ke).not.toHaveBeenCalled();
    expect(getErrorMessage(err)).toBe("Anda tidak berwenang mengakses fitur ini.");
  });

  it("membaca pesan error JSON dari respons unduhan berbentuk Blob", async () => {
    const isi = JSON.stringify({ message: "Masa berlaku akses data ini sudah habis.", code: "DISTRIBUSI_TIDAK_AKTIF" });
    responsGagal(410, new Blob([isi], { type: "application/json" }));

    const err = await panggilApi();

    expect(err.response.data.code).toBe("DISTRIBUSI_TIDAK_AKTIF");
    expect(getErrorMessage(err)).toBe("Masa berlaku akses data ini sudah habis.");
  });
});

describe("getErrorMessage", () => {
  it("menggabungkan semua pesan validasi 422", () => {
    const err = { response: { status: 422, data: { errors: { nama: ["Nama wajib diisi."], kode: ["Kode sudah dipakai."] } } } };

    expect(getErrorMessage(err)).toBe("Nama wajib diisi. Kode sudah dipakai.");
  });

  it("memberi pesan jelas saat server tidak dapat dihubungi", () => {
    expect(getErrorMessage(new Error("Network Error"))).toBe("Tidak dapat terhubung ke server.");
  });

  it("memakai pesan tetap untuk file terlalu besar (413) dari Nginx", () => {
    const err = { response: { status: 413, data: "<html>413 Request Entity Too Large</html>" } };

    expect(getErrorMessage(err)).toBe("Ukuran file melebihi batas 100 MB.");
  });

  it("memakai pesan umum untuk error server tanpa pesan JSON", () => {
    const err = { response: { status: 502, data: "<html>Bad Gateway</html>" }, message: "Request failed with status code 502" };

    expect(getErrorMessage(err)).toBe("Terjadi kesalahan pada server. Silakan coba lagi atau hubungi Admin HR.");
  });

  it("422 berkode: pesan utama dari server tetap tampil bersama errors.file", () => {
    const err = { response: { status: 422, data: {
      message: "File berisi header kolom yang sama lebih dari sekali.", code: "HEADER_DUPLIKAT",
      errors: { file: ["Header duplikat: NIP, nip (kolom A, C)"] },
    } } };

    expect(getErrorMessage(err)).toBe("File berisi header kolom yang sama lebih dari sekali. Header duplikat: NIP, nip (kolom A, C)");
  });
});

describe("getErrorDetail", () => {
  const MENTAH = "Request failed with status code 422";
  const error422 = (data) => ({ response: { status: 422, data }, message: MENTAH });

  it("422 berkode dengan errors.file: pesan, kode, dan rincian terpisah", () => {
    expect(getErrorDetail(error422({
      message: "File berisi header kolom yang sama lebih dari sekali.", code: "HEADER_DUPLIKAT",
      errors: { file: ["Header duplikat: NIP, nip (kolom A, C)", "Header duplikat: Kota, KOTA (kolom D, E)"] },
    }))).toMatchObject({
      pesan: "File berisi header kolom yang sama lebih dari sekali.",
      code: "HEADER_DUPLIKAT",
      rincian: ["Header duplikat: NIP, nip (kolom A, C)", "Header duplikat: Kota, KOTA (kolom D, E)"],
    });
  });

  it("422 berkode tanpa errors (mis. KOLOM_NIP_TIDAK_ADA): pesan & kode dari server", () => {
    expect(getErrorDetail(error422({ message: "File tidak memiliki kolom NIP.", code: "KOLOM_NIP_TIDAK_ADA" })))
      .toMatchObject({ pesan: "File tidak memiliki kolom NIP.", code: "KOLOM_NIP_TIDAK_ADA", rincian: [] });
  });

  it("body JSON yang tidak terbaca axios (ada teks lain sebelum JSON) tetap dibaca", () => {
    const body = 'Deprecated: sesuatu di baris 12\n{"message":"File tidak dapat dibaca sebagai Excel .xlsx.","code":"FILE_TIDAK_VALID"}';

    expect(getErrorDetail(error422(body))).toMatchObject({ pesan: "File tidak dapat dibaca sebagai Excel .xlsx.", code: "FILE_TIDAK_VALID" });
  });

  it.each(["", "<html>Unprocessable</html>", null, {}, { message: "" }])(
    "tidak pernah menampilkan pesan mentah axios untuk 422 tanpa isi yang terbaca (%j)",
    (data) => {
      const { pesan } = getErrorDetail(error422(data));

      expect(pesan).not.toContain("Request failed");
      expect(pesan).toBe("Permintaan ditolak server (status 422). Silakan coba lagi atau hubungi Admin HR.");
    }
  );

  it("kode tanpa pesan: kode tetap disebut", () => {
    expect(getErrorDetail(error422({ code: "FILE_KOSONG" }))).toMatchObject({
      pesan: "Permintaan ditolak server (kode FILE_KOSONG).", code: "FILE_KOSONG",
    });
  });

  it("validasi isian biasa (tanpa kode) tetap berupa pesan per field", () => {
    expect(getErrorDetail(error422({ message: "Judul wajib diisi. (dan 1 kesalahan lainnya)", errors: {
      judul: ["Judul wajib diisi."], periode: ["Periode harus berformat tahun-bulan, misalnya 2026-10."],
    } }))).toMatchObject({ pesan: "Judul wajib diisi. Periode harus berformat tahun-bulan, misalnya 2026-10.", code: null, rincian: [] });
  });
});
