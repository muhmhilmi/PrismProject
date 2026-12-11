import { useState } from "react";
import { useTranslation } from "react-i18next";

// Daftar centang dengan pencarian, dipakai untuk memilih kolom (paket) dan
// divisi (pemberian akses).
// - items: [{ id, label, hint?, penanda?, badge? }] — hint ikut dicari, penanda = elemen di
//   samping label (mis. badge klasifikasi), badge = elemen tambahan di bawahnya
// - selected: array id terpilih; onChange menerima array id baru, urut sesuai items
// - groupBy (opsional): item => kunci grup; groups: [{ key, label }] menentukan urutan grup
// - disabled: hanya lihat (pencarian tetap bisa dipakai)
export default function ChecklistPicker({
  items,
  selected,
  onChange,
  groupBy,
  groups,
  searchPlaceholder,
  searchLabel,
  disabled = false,
}) {
  const { t } = useTranslation();
  const [cari, setCari] = useState("");

  const terpilih = new Set(selected);
  const kataCari = cari.trim().toLowerCase();
  const tampil =
    kataCari === ""
      ? items
      : items.filter(
          (item) => item.label.toLowerCase().includes(kataCari) || (item.hint ?? "").toLowerCase().includes(kataCari)
        );

  const kirim = (set) => onChange(items.filter((item) => set.has(item.id)).map((item) => item.id));

  const toggle = (id) => {
    const baru = new Set(terpilih);
    if (baru.has(id)) baru.delete(id);
    else baru.add(id);
    kirim(baru);
  };

  // Pilih/hapus semua hanya berlaku untuk item yang sedang tampil (hasil cari)
  const pilihSemua = () => kirim(new Set([...terpilih, ...tampil.map((item) => item.id)]));
  const hapusSemua = () => {
    const baru = new Set(terpilih);
    tampil.forEach((item) => baru.delete(item.id));
    kirim(baru);
  };

  const kisi = "grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-1";

  const daftarGrup = groupBy
    ? (groups ?? []).map((grup) => ({ ...grup, items: tampil.filter((item) => groupBy(item) === grup.key) }))
    : [{ key: "semua", label: null, items: tampil }];

  const renderItem = (item) => (
    <label key={item.id}
      className={`flex items-start gap-2 p-2 rounded-lg ${disabled ? "" : "hover:bg-permukaan cursor-pointer"}`}>
      <input type="checkbox" checked={terpilih.has(item.id)} onChange={() => toggle(item.id)} disabled={disabled}
        aria-label={item.label} className="mt-1" />
      <span className="min-w-0">
        <span className="flex flex-wrap items-center gap-2">
          <span className="text-sm text-teks">{item.label}</span>
          {item.penanda}
        </span>
        {item.hint && <span className="block text-xs text-redup font-mono truncate">{item.hint}</span>}
        {item.badge}
      </span>
    </label>
  );

  return (
    <div className="border border-garis rounded-xl">
      <div className="p-3 border-b border-garis flex flex-col md:flex-row md:items-center gap-3">
        <input type="search" value={cari} onChange={(e) => setCari(e.target.value)}
          placeholder={searchPlaceholder} aria-label={searchLabel ?? t("checklist.cari")}
          className="isian flex-1" />
        <p className="text-sm text-redup whitespace-nowrap" aria-live="polite">
          {t("checklist.terpilih", { terpilih: selected.length, total: items.length })}
        </p>
        {!disabled && (
          <div className="flex gap-2">
            <button type="button" onClick={pilihSemua} disabled={tampil.length === 0}
              className="px-3 py-1 text-sm bg-utama-muda text-utama rounded-lg disabled:opacity-50">
              {t("checklist.pilihSemua", { jumlah: tampil.length })}
            </button>
            <button type="button" onClick={hapusSemua} disabled={tampil.length === 0}
              className="px-3 py-1 text-sm bg-netral-muda text-teks rounded-lg disabled:opacity-50">
              {t("checklist.hapusSemua", { jumlah: tampil.length })}
            </button>
          </div>
        )}
      </div>

      <div className="p-3 max-h-[28rem] overflow-y-auto space-y-4">
        {tampil.length === 0 && <p className="text-sm text-redup text-center py-4">{t("checklist.tidakAda")}</p>}

        {daftarGrup
          .filter((grup) => grup.items.length > 0)
          .map((grup) =>
            grup.label ? (
              <fieldset key={grup.key}>
                <legend className="text-sm font-semibold text-teks mb-1">
                  {t("checklist.judulGrup", {
                    label: grup.label,
                    terpilih: grup.items.filter((item) => terpilih.has(item.id)).length,
                    total: grup.items.length,
                  })}
                </legend>
                <div className={kisi}>{grup.items.map(renderItem)}</div>
              </fieldset>
            ) : (
              <div key={grup.key} className={kisi}>
                {grup.items.map(renderItem)}
              </div>
            )
          )}
      </div>
    </div>
  );
}
