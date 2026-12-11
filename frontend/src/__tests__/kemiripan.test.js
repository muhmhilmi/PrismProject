import { describe, expect, it } from "vitest";
import { cariNilai, skor } from "../utils/kemiripan";

const NILAI = ["FUNGSIONAL", "MANAJEMEN ATAS", "MANAJEMEN MENENGAH", "SUPERVISORI ATAS", "SUPERVISORI DASAR"];

describe("pencarian nilai tahan salah ketik (v4)", () => {
  it("skor sama dengan Kemiripan.php untuk singkatan & salah ketik", () => {
    expect(skor("Tgl Lahir", "Tanggal Lahir")).toBeGreaterThanOrEqual(0.6);
    expect(skor("Tanggal Lahr", "Tanggal Lahir")).toBeGreaterThanOrEqual(0.6);
    expect(skor("Tanggal Masuk", "Tanggal Lahir")).toBeLessThan(0.6);
    expect(skor("nama", "NAMA")).toBe(1);
  });

  it("potongan kata, salah ketik, dan singkatan menemukan nilai", () => {
    expect(cariNilai("atas", NILAI).map((h) => h.nilai)).toEqual(["MANAJEMEN ATAS", "SUPERVISORI ATAS"]);
    expect(cariNilai("manajmen menegah", NILAI)[0].nilai).toBe("MANAJEMEN MENENGAH");
    expect(cariNilai("spv dasar", NILAI)[0].nilai).toBe("SUPERVISORI DASAR");
    expect(cariNilai("qwerty", NILAI)).toEqual([]);
  });

  it("kamus sinonim hanya menyarankan nilai yang ada di data", () => {
    const sinonim = [{ frasa: "pejabat", nilai: "MANAJEMEN ATAS" }, { frasa: "pejabat", nilai: "DIREKSI" }];
    expect(cariNilai("pejabat", NILAI, sinonim)).toEqual([{ nilai: "MANAJEMEN ATAS", lewat: "pejabat" }]);
  });

  it("tanpa ketikan: daftar awal apa adanya, dibatasi", () => {
    expect(cariNilai("", NILAI, [], 2).map((h) => h.nilai)).toEqual(["FUNGSIONAL", "MANAJEMEN ATAS"]);
  });
});

describe("pencarian kolom (v4)", () => {
  it("menemukan kolom lewat nama, singkatan, kode, atau alias", async () => {
    const { skorKolom } = await import("../utils/kemiripan");
    const lahir = { nama: "Birth date", kode: "birth_date", alias: [{ nama: "Tanggal Lahir" }] };
    expect(skorKolom("tgl lahir", lahir)).toBeGreaterThan(0);
    expect(skorKolom("birth", lahir)).toBeGreaterThan(0);
    expect(skorKolom("golongan darah", lahir)).toBe(0);
    expect(skor("manajer atas", "MANAJEMEN ATAS")).toBeGreaterThanOrEqual(0.75);
  });
});
