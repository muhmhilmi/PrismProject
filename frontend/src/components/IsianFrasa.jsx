import { useState } from "react";
import { useTranslation } from "react-i18next";
import { LuX } from "react-icons/lu";

// Daftar frasa bebas (kriteria pegawai, data yang dibutuhkan): ketik lalu Enter/Tambah, hapus per
// frasa. Koma juga memisahkan frasa, karena PIC sering menulis "nama, NIP, tgl lahir" sekaligus.
export default function IsianFrasa({ id, label, bantuan, contoh, nilai, onChange, maks = 20, disabled = false }) {
  const { t } = useTranslation();
  const [ketik, setKetik] = useState("");

  const tambah = () => {
    const baru = ketik.split(",").map((f) => f.trim()).filter(Boolean);
    const gabung = [...nilai];
    for (const f of baru) {
      if (!gabung.some((g) => g.toLowerCase() === f.toLowerCase()) && gabung.length < maks) gabung.push(f.slice(0, 200));
    }
    if (gabung.length !== nilai.length) onChange(gabung);
    setKetik("");
  };

  return (
    <div>
      <label htmlFor={id} className="block text-sm font-semibold text-tinta mb-1">{label}</label>
      {bantuan && <p className="text-xs text-redup mb-1.5">{bantuan}</p>}
      {nilai.length > 0 && (
        <ul className="flex flex-wrap gap-1.5 mb-2" aria-label={label}>
          {nilai.map((f) => (
            <li key={f} className="chip">
              {f}
              <button type="button" disabled={disabled} aria-label={t("filter.hapusNilai", { nilai: f })}
                onClick={() => onChange(nilai.filter((x) => x !== f))} className="chip-hapus">
                <LuX aria-hidden="true" />
              </button>
            </li>
          ))}
        </ul>
      )}
      <div className="flex gap-2">
        <input id={id} value={ketik} onChange={(e) => setKetik(e.target.value)} maxLength={400} disabled={disabled}
          placeholder={contoh} className="isian flex-1" autoComplete="off"
          onKeyDown={(e) => {
            if (e.key === "Enter") {
              e.preventDefault();
              tambah();
            }
          }}
          onBlur={() => ketik.trim() && tambah()} />
        <button type="button" onClick={tambah} disabled={disabled || !ketik.trim()} className="btn btn-sekunder">{t("filter.tambah")}</button>
      </div>
    </div>
  );
}
