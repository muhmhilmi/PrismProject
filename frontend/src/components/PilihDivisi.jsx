import { useEffect, useId, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { LuChevronDown } from "react-icons/lu";

// Dropdown berisi checklist untuk memilih beberapa divisi sekaligus. Panelnya melayang di atas
// isi form dan setinggi maksimal 320px. Esc atau klik di luar menutupnya; setelah Esc, fokus
// kembali ke tombol. Pilih semua dan Kosongkan hanya berlaku untuk hasil pencarian yang tampil.
export default function PilihDivisi({ labelId, items, selected, onChange, disabled = false }) {
  const { t } = useTranslation();
  const [buka, setBuka] = useState(false);
  const [cari, setCari] = useState("");
  const wadah = useRef(null);
  const tombol = useRef(null);
  const teksId = useId();

  useEffect(() => {
    if (!buka) return undefined;
    const klikLuar = (e) => {
      if (!wadah.current.contains(e.target)) setBuka(false);
    };
    const tombolEsc = (e) => {
      if (e.key === "Escape") {
        setBuka(false);
        tombol.current.focus();
      }
    };
    document.addEventListener("mousedown", klikLuar);
    document.addEventListener("keydown", tombolEsc);
    return () => {
      document.removeEventListener("mousedown", klikLuar);
      document.removeEventListener("keydown", tombolEsc);
    };
  }, [buka]);

  const terpilih = new Set(selected);
  const kataCari = cari.trim().toLowerCase();
  const tampil = kataCari === ""
    ? items
    : items.filter((item) => item.label.toLowerCase().includes(kataCari) || (item.hint ?? "").toLowerCase().includes(kataCari));

  const kirim = (set) => onChange(items.filter((item) => set.has(item.id)).map((item) => item.id));
  const toggle = (id) => {
    const baru = new Set(terpilih);
    if (baru.has(id)) baru.delete(id);
    else baru.add(id);
    kirim(baru);
  };
  const pilihSemua = () => kirim(new Set([...terpilih, ...tampil.map((item) => item.id)]));
  const kosongkan = () => {
    const baru = new Set(terpilih);
    tampil.forEach((item) => baru.delete(item.id));
    kirim(baru);
  };

  const dipilih = items.filter((item) => terpilih.has(item.id));
  const teks =
    dipilih.length === 0 ? t("pemberian.form.pilihDivisi")
      : dipilih.length === 1 ? dipilih[0].label
        : t("pemberian.form.divisiTerpilih", { jumlah: dipilih.length });
  const tautan = "text-utama underline disabled:opacity-50 disabled:no-underline";

  return (
    <div ref={wadah} className="relative">
      <button ref={tombol} type="button" disabled={disabled} onClick={() => setBuka((b) => !b)} aria-expanded={buka}
        aria-labelledby={`${labelId} ${teksId}`} className="isian flex items-center justify-between gap-2 text-left">
        <span id={teksId} className="truncate">{teks}</span>
        <LuChevronDown aria-hidden="true" className="shrink-0" />
      </button>

      {buka && (
        <div className="absolute left-0 right-0 top-full z-30 mt-1 flex max-h-80 flex-col gap-2 rounded-xl border border-garis bg-kartu p-3 shadow-xl">
          {/* Tombol pembuka tetap ada, tetapi pengguna langsung bisa mengetik untuk mencari */}
          <input type="search" value={cari} onChange={(e) => setCari(e.target.value)} autoFocus onKeyDown={(e) => e.key === "Enter" && e.preventDefault()}
            placeholder={t("pemberian.form.cariDivisi")} aria-label={t("pemberian.form.cariDivisi")} className="isian py-1.5 text-sm" />

          <div className="flex items-center justify-between gap-3 whitespace-nowrap text-xs">
            <p className="text-redup" aria-live="polite">{t("pemberian.form.jumlahDipilih", { terpilih: dipilih.length, total: items.length })}</p>
            <div className="flex gap-3">
              <button type="button" onClick={pilihSemua} disabled={tampil.length === 0} className={tautan}>{t("pemberian.form.pilihSemua")}</button>
              <button type="button" onClick={kosongkan} disabled={tampil.length === 0} className={tautan}>{t("pemberian.form.kosongkan")}</button>
            </div>
          </div>

          {tampil.length === 0 ? (
            <p className="py-3 text-center text-sm text-redup">{t("checklist.tidakAda")}</p>
          ) : (
            <ul className="min-h-0 flex-1 overflow-y-auto">
              {tampil.map((item) => (
                <li key={item.id}>
                  <label title={item.label} className="flex cursor-pointer items-center gap-2 rounded px-1 py-1 text-sm text-teks hover:bg-utama-muda">
                    <input type="checkbox" checked={terpilih.has(item.id)} onChange={() => toggle(item.id)} className="shrink-0" />
                    <span className="flex min-w-0 gap-1">
                      <span className="min-w-0 truncate">{item.label}</span>
                      {item.hint && <span className="shrink-0 text-redup">· {item.hint}</span>}
                    </span>
                  </label>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </div>
  );
}
