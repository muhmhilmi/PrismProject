import { afterEach, describe, expect, it, vi } from "vitest";
import api from "../services/api";
import { dataSayaAPI, namaFileDari } from "../services/dataSayaAPI";

vi.mock("../services/api", () => ({ default: { get: vi.fn(), post: vi.fn() } }));

afterEach(() => vi.restoreAllMocks());

describe("namaFileDari", () => {
  it.each([
    ['attachment; filename="PRISM_2026-10_KOMKORP_20261105T1000.xlsx"', "PRISM_2026-10_KOMKORP_20261105T1000.xlsx"],
    ["attachment; filename=PRISM_2026-10_KEU.xlsx", "PRISM_2026-10_KEU.xlsx"],
    ["attachment; filename*=UTF-8''PRISM_2026-10_SDM%20A.xlsx", "PRISM_2026-10_SDM A.xlsx"],
    [undefined, "PRISM.xlsx"],
  ])("%s → %s", (header, nama) => {
    expect(namaFileDari(header)).toBe(nama);
  });
});

describe("dataSayaAPI.unduh", () => {
  it("meminta blob lalu menyimpannya dengan nama dari server", async () => {
    const blob = new Blob(["xlsx"]);
    api.post.mockResolvedValue({ data: blob, headers: { "content-disposition": 'attachment; filename="PRISM_X.xlsx"' } });
    URL.createObjectURL = vi.fn(() => "blob:uji");
    URL.revokeObjectURL = vi.fn();
    const klik = vi.spyOn(HTMLAnchorElement.prototype, "click").mockImplementation(() => {});

    const nama = await dataSayaAPI.unduh("d1", { setuju: true });

    expect(nama).toBe("PRISM_X.xlsx");
    expect(api.post).toHaveBeenCalledWith("/api/data-saya/d1/unduh", { setuju: true }, { responseType: "blob" });
    expect(URL.createObjectURL).toHaveBeenCalledWith(blob);
    expect(klik).toHaveBeenCalledOnce();
    expect(URL.revokeObjectURL).toHaveBeenCalledWith("blob:uji");
    expect(document.querySelector("a[download]")).toBeNull();
  });

  it("body error berupa Blob JSON diubah menjadi objek agar pesan & code server terbaca", async () => {
    const json = { message: "Pernyataan berubah.", code: "PERNYATAAN_BERUBAH" };
    const err = Object.assign(new Error("gagal"), {
      response: { status: 409, data: new Blob([JSON.stringify(json)], { type: "application/json" }) },
    });
    api.post.mockRejectedValue(err);

    await expect(dataSayaAPI.unduh("d1", {})).rejects.toBe(err);
    expect(err.response.data).toEqual(json);
  });

  it("body error Blob yang bukan JSON dibiarkan apa adanya", async () => {
    const blob = new Blob(["<html>502</html>"]);
    const err = Object.assign(new Error("gagal"), { response: { status: 502, data: blob } });
    api.post.mockRejectedValue(err);

    await expect(dataSayaAPI.unduh("d1", {})).rejects.toBe(err);
    expect(err.response.data).toBe(blob);
  });
});
