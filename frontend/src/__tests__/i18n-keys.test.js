import { describe, expect, it } from "vitest";
import id from "../locales/id.json";
import en from "../locales/en.json";

// Ubah objek bertingkat menjadi { "divisi.kolom.kode": "Kode", ... }
const ratakan = (objek, awalan = "") =>
  Object.entries(objek).reduce((hasil, [kunci, nilai]) => {
    const jalur = awalan ? `${awalan}.${kunci}` : kunci;
    return typeof nilai === "object" ? { ...hasil, ...ratakan(nilai, jalur) } : { ...hasil, [jalur]: nilai };
  }, {});

const placeholder = (teks) => (teks.match(/{{\s*\w+\s*}}/g) || []).sort();

const teksId = ratakan(id);
const teksEn = ratakan(en);

describe("file terjemahan (TEST-121)", () => {
  it("id.json dan en.json memiliki key yang sama persis", () => {
    expect(Object.keys(teksEn).sort()).toEqual(Object.keys(teksId).sort());
  });

  it("tidak ada teks terjemahan yang kosong", () => {
    const kosong = [...Object.entries(teksId), ...Object.entries(teksEn)]
      .filter(([, nilai]) => typeof nilai !== "string" || nilai.trim() === "")
      .map(([kunci]) => kunci);

    expect(kosong).toEqual([]);
  });

  it("en.json tidak memuat kata Indonesia yang pernah tertinggal di menu & judul", () => {
    const tertinggal = Object.entries(teksEn)
      .filter(([, nilai]) => /\b(manajemen|pernyataan|riwayat|saya|tersedia|unduhan)\b/i.test(nilai))
      .map(([kunci]) => kunci);

    expect(tertinggal).toEqual([]);
  });

  it("setiap kunci tetap yang dipanggil lewat t(\"…\") di kode ada di file terjemahan", () => {
    // Kunci dinamis (template literal) tidak bisa diperiksa statis; yang dicek hanya string biasa
    const berkas = import.meta.glob(["../**/*.{js,jsx}", "!../__tests__/**"], { query: "?raw", import: "default", eager: true });
    const bertingkat = new Set(Object.keys(teksId).flatMap((k) => k.split(".").map((_, i, a) => a.slice(0, i + 1).join("."))));
    const hilang = Object.entries(berkas).flatMap(([nama, isi]) =>
      [...isi.matchAll(/\bt\(\s*"([a-zA-Z0-9_.]+)"/g)]
        .map((m) => m[1])
        .filter((kunci) => kunci.includes(".") && !bertingkat.has(kunci))
        .map((kunci) => `${nama}: ${kunci}`));

    expect(hilang).toEqual([]);
  });

  it("placeholder seperti {{nama}} sama di kedua bahasa", () => {
    const berbeda = Object.keys(teksId).filter(
      (kunci) => JSON.stringify(placeholder(teksId[kunci])) !== JSON.stringify(placeholder(teksEn[kunci] ?? ""))
    );

    expect(berbeda).toEqual([]);
  });
});
