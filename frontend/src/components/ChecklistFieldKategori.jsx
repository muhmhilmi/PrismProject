import { useId, useState } from "react";
import { useTranslation } from "react-i18next";
import { kelompokkanKolom, WARNA_TITIK } from "../utils/kategoriKolom";
import { skorKolom } from "../utils/kemiripan";

// Titik warna tingkat sensitivitas. Teksnya dibaca pembaca layar dan muncul sebagai tooltip,
// jadi tingkatnya tidak hanya dibedakan lewat warna.
function TitikSensitivitas({ id, klasifikasi }) {
  const { t } = useTranslation();
  const teks = t(`pemberian.form.sensitivitas.${klasifikasi}`);

  return (
    <span id={id} title={teks} className={`inline-block h-3 w-3 shrink-0 rounded-full ${WARNA_TITIK[klasifikasi] ?? WARNA_TITIK.sensitif}`}>
      <span className="sr-only">{teks}</span>
    </span>
  );
}

function BarisField({ kolom, terpilih, onToggle, disabled }) {
  const { t } = useTranslation();
  const titikId = useId();

  return (
    <div className="flex items-center justify-between gap-3 py-0.5">
      <label className="flex items-center gap-2 text-sm text-teks min-w-0">
        <input type="checkbox" checked={terpilih} onChange={() => onToggle(kolom.id)} disabled={disabled} aria-describedby={titikId} />
        <span>
          {kolom.nama}
          {!kolom.is_active && <span className="block text-xs text-peringatan">{t("pemberian.paket.nonaktif")}</span>}
        </span>
      </label>
      <TitikSensitivitas id={titikId} klasifikasi={kolom.klasifikasi} />
    </div>
  );
}

// Judul kategori menempel saat digulir. Memakai role="group", karena <legend> tidak bisa sticky.
function GrupKategori({ grup, terpilih, onToggle, disabled }) {
  const { t } = useTranslation();
  const judulId = useId();

  return (
    <div role="group" aria-labelledby={judulId}>
      <p id={judulId} className="sticky top-0 z-10 bg-kartu py-1.5 text-xs font-semibold uppercase tracking-wide text-redup">
        {t(`kategoriKolom.${grup.kategori}`)}
      </p>
      <div className="grid grid-cols-1 md:grid-cols-2 md:gap-x-8">
        {grup.kolom.map((k) => (
          <BarisField key={k.id} kolom={k} terpilih={terpilih.has(k.id)} onToggle={onToggle} disabled={disabled} />
        ))}
      </div>
    </div>
  );
}

// v3: kolom dari beberapa jenis data (sheet) dikelompokkan per jenis data dulu, karena nama kolom
// seperti "NIP" bisa ada di banyak sheet
function GrupLembar({ nama, jumlahTerpilih, total, children }) {
  const { t } = useTranslation();
  const judulId = useId();

  return (
    <div role="group" aria-labelledby={judulId} className="border-t border-garis pt-3 first:border-t-0">
      <p id={judulId} className="flex items-baseline justify-between gap-3 pb-1 font-semibold text-tinta">
        {nama}
        <span className="text-xs font-normal text-redup">{t("pemberian.form.jumlahDipilih", { terpilih: jumlahTerpilih, total })}</span>
      </p>
      {children}
    </div>
  );
}

// Checklist field dua kolom per kategori, digulir di dalam kotak. Pencarian hanya menyaring
// yang tampil; field terpilih yang sedang tersaring tetap ikut tersimpan. v4: pencarian tahan salah
// ketik & singkatan ("tgl lahir" menemukan "Tanggal Lahir"), juga lewat kode & alias kolom.
export default function ChecklistFieldKategori({ kolom, selected, onChange, disabled = false }) {
  const { t } = useTranslation();
  const [cari, setCari] = useState("");
  const terpilih = new Set(selected);

  const perLembar = [...kolom.reduce((peta, k) => peta.set(k.lembar?.id ?? 0, [...(peta.get(k.lembar?.id ?? 0) ?? []), k]), new Map())];

  const kataCari = cari.trim();
  const tampil = kataCari === "" ? kolom : kolom.filter((k) => skorKolom(kataCari, k) > 0);

  const toggle = (id) => {
    const baru = new Set(terpilih);
    if (baru.has(id)) baru.delete(id);
    else baru.add(id);
    // Urut seperti daftar, agar yang dikirim tidak bergantung urutan klik
    onChange(kolom.filter((k) => baru.has(k.id)).map((k) => k.id));
  };

  return (
    <div className="space-y-2">
      <div className="flex items-center gap-3">
        {/* Enter tidak boleh menyimpan form dari kotak cari */}
        <input type="search" value={cari} onChange={(e) => setCari(e.target.value)} onKeyDown={(e) => e.key === "Enter" && e.preventDefault()}
          placeholder={t("pemberian.form.cariField")} aria-label={t("pemberian.form.cariField")} className="isian min-w-0 flex-1 py-1.5 text-sm" />
        <p className="whitespace-nowrap text-xs text-redup" aria-live="polite">
          {t("pemberian.form.jumlahDipilih", { terpilih: selected.length, total: kolom.length })}
        </p>
      </div>

      <div role="region" aria-label={t("pemberian.form.daftarField")} tabIndex={0}
        className="relative max-h-[450px] space-y-2 overflow-y-auto rounded-xl border border-garis px-4 pb-3">
        {tampil.length === 0 && <p className="py-6 text-center text-sm text-redup">{t("checklist.tidakAda")}</p>}
        {tampil.length > 0 && perLembar.length <= 1 && kelompokkanKolom(tampil).map((grup) => (
          <GrupKategori key={grup.kategori} grup={grup} terpilih={terpilih} onToggle={toggle} disabled={disabled} />
        ))}
        {tampil.length > 0 && perLembar.length > 1 && perLembar.map(([id, semua]) => {
          const isi = tampil.filter((k) => (k.lembar?.id ?? 0) === id);
          if (isi.length === 0) return null;
          return (
            <GrupLembar key={id} nama={semua[0].lembar?.nama ?? ""} total={semua.length} jumlahTerpilih={semua.filter((k) => terpilih.has(k.id)).length}>
              {kelompokkanKolom(isi).map((grup) => (
                <GrupKategori key={grup.kategori} grup={grup} terpilih={terpilih} onToggle={toggle} disabled={disabled} />
              ))}
            </GrupLembar>
          );
        })}
      </div>
    </div>
  );
}
