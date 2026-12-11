import { useEffect, useId, useState } from "react";
import { kelompokLembar } from "../utils/kategoriKolom";
import { useTranslation } from "react-i18next";
import { dataSayaAPI } from "../services/dataSayaAPI";
import { templateUnduhAPI } from "../services/templateUnduhAPI";
import FilterBarisEditor from "./FilterBarisEditor";
import { filterLengkap } from "../utils/filterBaris";
import { formatAngka } from "../utils/format";

// Persempit isi file sebelum unduh (FR-151) dan template tersimpan (FR-152). Semuanya opsional;
// kewenangan tetap diperiksa server. nilai: { kolom: [kode] | null, filter }; onChange(nilaiBaru)
export default function PengaturanUnduhan({ distribusiId, detail, nilai, onChange, disabled }) {
  const { t, i18n } = useTranslation();
  const idTemplate = useId();
  const [buka, setBuka] = useState(false);
  const [template, setTemplate] = useState([]);
  const [namaTemplate, setNamaTemplate] = useState("");
  const [pesanTemplate, setPesanTemplate] = useState("");
  const [jumlah, setJumlah] = useState(null);

  const kolomPaket = detail.kolom;
  const kolomSaring = kolomPaket.filter((k) => k.dapat_disaring);
  const terpilih = nilai.kolom ?? kolomPaket.map((k) => k.kode);
  const filter = filterLengkap(nilai.filter);

  useEffect(() => {
    if (!buka) return undefined;
    let aktif = true;
    templateUnduhAPI.fetchAll().then((d) => aktif && setTemplate(d)).catch(() => {});
    return () => {
      aktif = false;
    };
  }, [buka]);

  // Jumlah baris mengikuti filter pilihan (ditunda sebentar agar tidak memanggil server per ketikan)
  const kunciFilter = JSON.stringify(filter);
  useEffect(() => {
    if (!buka) return undefined;
    let aktif = true;
    const jeda = setTimeout(() => {
      dataSayaAPI.pratinjau(distribusiId, filter).then((d) => aktif && setJumlah(d.jumlah_baris)).catch(() => aktif && setJumlah(null));
    }, 400);
    return () => {
      aktif = false;
      clearTimeout(jeda);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [buka, distribusiId, kunciFilter]);

  const toggleKolom = (kode) => {
    const set = new Set(terpilih);
    if (set.has(kode)) set.delete(kode);
    else set.add(kode);
    const daftar = kolomPaket.map((k) => k.kode).filter((k) => set.has(k));
    onChange({ ...nilai, kolom: daftar.length === kolomPaket.length ? null : daftar });
  };

  const pakaiTemplate = (id) => {
    const tpl = template.find((x) => String(x.id) === id);
    if (!tpl) return;
    const ada = new Set(kolomPaket.map((k) => k.kode));
    // Kolom template yang sudah bukan kewenangan divisi diabaikan (BR-152)
    const kolom = tpl.kolom ? tpl.kolom.filter((k) => ada.has(k)) : null;
    onChange({ ...nilai, kolom: kolom?.length ? kolom : null, filter: tpl.filter });
  };

  const simpanTemplate = async () => {
    try {
      await templateUnduhAPI.simpan({ nama: namaTemplate.trim(), kolom: nilai.kolom, filter });
      setTemplate(await templateUnduhAPI.fetchAll());
      setPesanTemplate(t("sesuaikan.templateTersimpan", { nama: namaTemplate.trim() }));
      setNamaTemplate("");
    } catch {
      setPesanTemplate(t("sesuaikan.templateGagal"));
    }
  };

  return (
    <section className="rounded-xl border border-garis">
      <button type="button" onClick={() => setBuka((b) => !b)} aria-expanded={buka}
        className="flex w-full items-center justify-between px-3 py-2 text-sm font-semibold text-tinta">
        {t("sesuaikan.judul")}
        <span className="text-xs font-normal text-redup">{buka ? t("sesuaikan.tutup") : t("sesuaikan.opsional")}</span>
      </button>

      {buka && (
        <div className="space-y-4 border-t border-garis p-3">
          {template.length > 0 && (
            <div>
              <label htmlFor={idTemplate} className="block text-xs font-semibold text-tinta mb-1">{t("sesuaikan.pakaiTemplate")}</label>
              <select id={idTemplate} defaultValue="" onChange={(e) => pakaiTemplate(e.target.value)} disabled={disabled} className="isian pl-2.5 text-sm">
                <option value="">{t("sesuaikan.pilihTemplate")}</option>
                {template.map((tpl) => <option key={tpl.id} value={tpl.id}>{tpl.nama}</option>)}
              </select>
            </div>
          )}

          <fieldset disabled={disabled}>
            <legend className="text-xs font-semibold text-tinta mb-1">{t("sesuaikan.kolom", { jumlah: terpilih.length, total: kolomPaket.length })}</legend>
            <div className="max-h-48 space-y-2 overflow-y-auto">
              {kelompokLembar(kolomPaket).map((g) => (
                <div key={g.lembar ?? "-"}>
                  {/* v3: satu sheet per jenis data di file unduhan */}
                  {g.lembar && <p className="text-xs font-semibold text-redup">{t("pernyataanModal.sheet", { nama: g.lembar })}</p>}
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-1">
                    {g.kolom.map((k) => (
                      <label key={k.kode} className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={terpilih.includes(k.kode)} onChange={() => toggleKolom(k.kode)}
                          disabled={terpilih.length === 1 && terpilih.includes(k.kode)} />
                        {k.nama}
                        {k.samarkan && <span className="lencana bg-netral-muda text-netral">{t("sesuaikan.tersamar")}</span>}
                      </label>
                    ))}
                  </div>
                </div>
              ))}
            </div>
          </fieldset>

          <FilterBarisEditor filter={nilai.filter} disabled={disabled} judul={t("sesuaikan.filter")}
            kolom={kolomSaring.map((k) => ({ kode: k.kode, nama: k.nama }))}
            muatNilai={(kode) => dataSayaAPI.nilai(distribusiId, kode)}
            onChange={(f) => onChange({ ...nilai, filter: f })} />
          <p className="text-sm text-tinta" aria-live="polite">
            {jumlah === null ? t("sesuaikan.menghitung") : t("sesuaikan.jumlahBaris", { jumlah: formatAngka(jumlah, i18n.language) })}
          </p>

          <div className="flex flex-wrap items-end gap-2">
            <div className="flex-1 min-w-40">
              <label htmlFor={`${idTemplate}-nama`} className="block text-xs font-semibold text-tinta mb-1">{t("sesuaikan.simpanSebagai")}</label>
              <input id={`${idTemplate}-nama`} value={namaTemplate} onChange={(e) => setNamaTemplate(e.target.value)} maxLength={100}
                disabled={disabled} className="isian text-sm" placeholder={t("sesuaikan.contohNama")} />
            </div>
            <button type="button" onClick={simpanTemplate} disabled={disabled || !namaTemplate.trim()} className="btn btn-sekunder text-sm">
              {t("sesuaikan.simpanTemplate")}
            </button>
          </div>
          {pesanTemplate && <p className="text-xs text-redup" aria-live="polite">{pesanTemplate}</p>}

        </div>
      )}
    </section>
  );
}
