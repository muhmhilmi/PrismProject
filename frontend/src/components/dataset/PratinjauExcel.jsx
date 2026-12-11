import { useEffect, useMemo, useState } from "react";
import { useTranslation } from "react-i18next";
import { LuFileSpreadsheet, LuLoaderCircle, LuRows3, LuColumns3, LuLayers } from "react-icons/lu";
import { datasetAPI } from "../../services/datasetAPI";
import { getErrorMessage } from "../../services/api";
import { formatUkuran } from "../../utils/format";

const hurufKolom = (indeks) => {
  let angka = indeks + 1;
  let hasil = "";
  while (angka > 0) {
    const sisa = (angka - 1) % 26;
    hasil = String.fromCharCode(65 + sisa) + hasil;
    angka = Math.floor((angka - 1) / 26);
  }
  return hasil;
};

const tampilkanNilai = (nilai) => {
  if (nilai == null) return "";
  if (typeof nilai === "object") {
    if (nilai.date) return nilai.date;
    if (nilai.value) return String(nilai.value);
    return JSON.stringify(nilai);
  }
  return String(nilai);
};

export default function PratinjauExcel({ datasetId, daftarLembar = [] }) {
  const { i18n } = useTranslation();
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [aktif, setAktif] = useState(daftarLembar?.[0]?.posisi ?? 1);

  useEffect(() => {
    let hidup = true;
    setLoading(true);
    setError("");
    datasetAPI.fetchPreview(datasetId, aktif)
      .then((hasil) => {
        if (hidup) setData(hasil);
      })
      .catch((err) => hidup && setError(getErrorMessage(err)))
      .finally(() => hidup && setLoading(false));
    return () => { hidup = false; };
  }, [datasetId, aktif]);

  const sheet = useMemo(() => data?.lembar?.[0], [data]);

  if (loading) {
    return (
      <section className="kartu p-5" aria-live="polite">
        <div className="flex items-center gap-3 text-redup">
          <LuLoaderCircle className="animate-spin text-xl text-utama" aria-hidden="true" />
          <span className="text-sm">Menyiapkan preview workbook...</span>
        </div>
      </section>
    );
  }

  if (error) {
    return (
      <section className="kartu border border-garis p-5">
        <div className="flex items-start gap-3">
          <LuFileSpreadsheet className="mt-0.5 text-xl text-redup" aria-hidden="true" />
          <div>
            <h3 className="font-semibold text-tinta">Preview Excel tidak tersedia</h3>
            <p className="mt-1 text-sm text-redup">{error}</p>
            <p className="mt-2 text-xs text-redup">File sumber tetap tersimpan privat dan proses pemetaan dapat dilanjutkan.</p>
          </div>
        </div>
      </section>
    );
  }

  if (!data || !sheet) return null;

  const jumlahKolom = Math.max(sheet.header?.length ?? 0, ...(sheet.baris ?? []).map((baris) => baris.nilai?.length ?? 0), 0);
  const jumlahTerisi = (sheet.baris ?? []).filter((baris) => baris.nilai?.some((nilai) => tampilkanNilai(nilai).trim() !== "")).length;

  return (
    <section className="kartu overflow-hidden" aria-labelledby="judul-pratinjau-excel">
      <div className="flex flex-col gap-4 border-b border-garis p-5 sm:flex-row sm:items-center sm:justify-between">
        <div className="flex min-w-0 items-center gap-3">
          <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600">
            <LuFileSpreadsheet className="text-2xl" aria-hidden="true" />
          </div>
          <div className="min-w-0">
            <h3 id="judul-pratinjau-excel" className="font-bold text-tinta">Excel Preview</h3>
            <p className="truncate text-xs text-redup" title={data.nama_file}>{data.nama_file}</p>
          </div>
        </div>
        <div className="flex flex-wrap gap-2 text-xs">
          <span className="inline-flex items-center gap-1.5 rounded-lg bg-latar px-2.5 py-2 text-redup">
            <LuLayers aria-hidden="true" /> {daftarLembar.length} sheet
          </span>
          <span className="inline-flex items-center gap-1.5 rounded-lg bg-latar px-2.5 py-2 text-redup">
            <LuRows3 aria-hidden="true" /> {sheet.baris.length} baris ditampilkan
          </span>
          <span className="inline-flex items-center gap-1.5 rounded-lg bg-latar px-2.5 py-2 text-redup">
            <LuColumns3 aria-hidden="true" /> {jumlahKolom} kolom
          </span>
          <span className="rounded-lg bg-latar px-2.5 py-2 text-redup">{formatUkuran(data.ukuran_file, i18n.language)}</span>
        </div>
      </div>

      {daftarLembar.length > 1 && (
        <div className="flex gap-1 overflow-x-auto border-b border-garis bg-latar/60 px-4 pt-3" role="tablist" aria-label="Worksheet Excel">
          {daftarLembar.map((item) => (
            <button key={item.posisi} type="button" role="tab" aria-selected={item.posisi === aktif}
              onClick={() => setAktif(item.posisi)}
              className={`max-w-56 shrink-0 truncate rounded-t-lg border border-b-0 px-3 py-2 text-xs font-semibold transition-colors ${
                item.posisi === aktif
                  ? "border-garis bg-kartu text-utama"
                  : "border-transparent text-redup hover:bg-kartu/70 hover:text-tinta"
              }`}>
              {item.nama_sheet}
            </button>
          ))}
        </div>
      )}

      <div className="overflow-auto">
        <table className="min-w-full border-collapse text-left text-xs">
          <thead className="sticky top-0 z-10">
            <tr className="bg-[#EAF1F5] text-[#526779] dark:bg-[#142A3A] dark:text-[#C1D0DC]">
              <th className="sticky left-0 z-20 w-12 border border-[#D7E1E8] bg-[#EAF1F5] px-3 py-2 text-center font-semibold dark:border-[#294153] dark:bg-[#142A3A]">#</th>
              {Array.from({ length: jumlahKolom }, (_, indeks) => (
                <th key={indeks} className="min-w-36 border border-[#D7E1E8] px-3 py-2 font-semibold dark:border-[#294153]">
                  {hurufKolom(indeks)}
                </th>
              ))}
            </tr>
            <tr className="bg-[#F5F8FA] text-tinta dark:bg-[#102437]">
              <th className="sticky left-0 z-20 border border-garis bg-[#F5F8FA] px-3 py-2 text-center text-redup dark:bg-[#102437]">1</th>
              {Array.from({ length: jumlahKolom }, (_, indeks) => (
                <th key={indeks} className="max-w-64 border border-garis px-3 py-2 font-semibold">
                  <span className="block truncate" title={tampilkanNilai(sheet.header?.[indeks])}>
                    {tampilkanNilai(sheet.header?.[indeks]) || <span className="font-normal italic text-redup">Kolom {hurufKolom(indeks)}</span>}
                  </span>
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {sheet.baris.map((baris, indeksBaris) => (
              <tr key={baris.nomor} className={indeksBaris % 2 ? "bg-latar/60" : "bg-kartu"}>
                <th className="sticky left-0 border border-garis bg-inherit px-3 py-2 text-center font-medium text-redup">{baris.nomor}</th>
                {Array.from({ length: jumlahKolom }, (_, indeks) => (
                  <td key={indeks} className="max-w-64 border border-garis px-3 py-2 text-tinta">
                    <span className="block truncate" title={tampilkanNilai(baris.nilai?.[indeks])}>
                      {tampilkanNilai(baris.nilai?.[indeks]) || <span className="text-redup/50">—</span>}
                    </span>
                  </td>
                ))}
              </tr>
            ))}
            {sheet.baris.length === 0 && (
              <tr><td colSpan={jumlahKolom + 1} className="px-4 py-10 text-center text-sm text-redup">Tidak ada baris data pada worksheet ini.</td></tr>
            )}
          </tbody>
        </table>
      </div>

      <div className="flex flex-col gap-1 border-t border-garis bg-latar/50 px-5 py-3 text-xs text-redup sm:flex-row sm:items-center sm:justify-between">
        <span>Menampilkan maksimal {data.batas_baris_per_sheet} baris data pertama per sheet.</span>
        <span>{jumlahTerisi} baris dengan data pada cuplikan ini · {sheet.nama}</span>
      </div>
    </section>
  );
}
