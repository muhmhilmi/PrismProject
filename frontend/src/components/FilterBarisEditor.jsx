import { useEffect, useId, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { LuPlus, LuTrash2, LuX } from "react-icons/lu";
import Istilah from "./Istilah";
import { cariNilai, normal } from "../utils/kemiripan";

const OPERATOR = ["sama", "mengandung"];
const KOSONG = { nilai: [], sinonim: [] };

// Syarat baris (FR-131, FR-151): ATAU dari kelompok, tiap kelompok DAN dari syarat.
// kolom: [{ kode, nama }] yang boleh dipakai; muatNilai(kode) → daftar nilai unik untuk saran,
// atau { nilai, sinonim } (v4) agar ketikan "pejabat" juga menemukan "MANAJEMEN ATAS".
export default function FilterBarisEditor({ filter, onChange, kolom, muatNilai, disabled = false, judul }) {
  const { t } = useTranslation();
  const [nilaiKolom, setNilaiKolom] = useState({});
  const atau = filter?.atau ?? [];

  // Saran nilai dimuat sekali per kolom yang dipakai
  const kodeDipakai = [...new Set(atau.flatMap((k) => k.dan.map((s) => s.kolom)).filter(Boolean))];
  useEffect(() => {
    let aktif = true;
    kodeDipakai.filter((kode) => nilaiKolom[kode] === undefined).forEach((kode) => {
      setNilaiKolom((n) => ({ ...n, [kode]: KOSONG }));
      muatNilai?.(kode)
        .then((d) => aktif && setNilaiKolom((n) => ({ ...n, [kode]: Array.isArray(d) ? { nilai: d, sinonim: [] } : { nilai: d?.nilai ?? [], sinonim: d?.sinonim ?? [] } })))
        .catch(() => {});
    });
    return () => {
      aktif = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [kodeDipakai.join("|")]);

  const kirim = (baru) => onChange(baru.length ? { atau: baru } : null);
  const ubahKelompok = (i, fn) => kirim(atau.map((k, j) => (j === i ? fn(k) : k)));
  const ubahSyarat = (i, s, fn) => ubahKelompok(i, (k) => ({ ...k, dan: k.dan.map((x, j) => (j === s ? fn(x) : x)) }));
  const syaratBaru = () => ({ kolom: kolom[0]?.kode ?? "", operator: "sama", nilai: [] });

  const namaKolom = (kode) => kolom.find((k) => k.kode === kode)?.nama ?? kode;

  return (
    <fieldset className="space-y-3" disabled={disabled}>
      <legend className="flex items-center gap-1.5 text-sm font-semibold text-tinta">{judul ?? t("filter.judul")} <Istilah kunci="batasan" /></legend>
      {kolom.length === 0 && <p className="text-xs text-redup">{t("filter.tidakAdaKolom")}</p>}
      {atau.length === 0 && kolom.length > 0 && <p className="text-sm text-redup">{t("filter.semuaBaris")}</p>}

      {atau.map((kelompok, i) => (
        <div key={i}>
          {i > 0 && <p className="text-xs font-bold text-utama uppercase my-2" aria-hidden="true">{t("filter.atau")}</p>}
          <div className="rounded-xl border border-garis p-3 space-y-2" role="group" aria-label={t("filter.kelompokKe", { nomor: i + 1 })}>
            <div className="flex items-center gap-2">
              <input value={kelompok.label ?? ""} onChange={(e) => ubahKelompok(i, (k) => ({ ...k, label: e.target.value }))}
                placeholder={t("filter.labelKelompok")} aria-label={t("filter.labelKelompok")} maxLength={200}
                className="isian flex-1 text-sm" />
              <button type="button" onClick={() => kirim(atau.filter((_, j) => j !== i))} className="btn btn-sekunder px-2 py-1.5"
                aria-label={t("filter.hapusKelompok", { nomor: i + 1 })} title={t("filter.hapusKelompok", { nomor: i + 1 })}>
                <LuTrash2 aria-hidden="true" />
              </button>
            </div>

            {kelompok.dan.map((s, j) => {
              return (
                <div key={j} className="space-y-1">
                  {j > 0 && <p className="text-xs font-semibold text-redup uppercase" aria-hidden="true">{t("filter.dan")}</p>}
                  <div className="grid grid-cols-1 md:grid-cols-[1fr_auto_2fr_auto] gap-2 items-start">
                    <select value={s.kolom} aria-label={t("filter.kolom")} className="isian pl-2.5 text-sm"
                      onChange={(e) => ubahSyarat(i, j, (x) => ({ ...x, kolom: e.target.value, nilai: [] }))}>
                      {kolom.map((k) => <option key={k.kode} value={k.kode}>{k.nama}</option>)}
                    </select>
                    <select value={s.operator} aria-label={t("filter.operator")} className="isian min-w-[9.5rem] pl-2.5 text-sm"
                      onChange={(e) => ubahSyarat(i, j, (x) => ({ ...x, operator: e.target.value }))}>
                      {OPERATOR.map((o) => <option key={o} value={o}>{t(`filter.op.${o}`)}</option>)}
                    </select>
                    <div>
                      <ul className="flex flex-wrap gap-1 mb-1" aria-label={t("filter.nilaiDipilih", { kolom: namaKolom(s.kolom) })}>
                        {s.nilai.map((n) => (
                          <li key={n} className="flex items-center gap-1 text-xs bg-utama-muda text-utama rounded-full pl-2 pr-1 py-0.5">
                            {n}
                            <button type="button" aria-label={t("filter.hapusNilai", { nilai: n })}
                              onClick={() => ubahSyarat(i, j, (x) => ({ ...x, nilai: x.nilai.filter((v) => v !== n) }))}>
                              <LuX aria-hidden="true" />
                            </button>
                          </li>
                        ))}
                      </ul>
                      <KotakNilai pilihan={nilaiKolom[s.kolom] ?? KOSONG} operator={s.operator} terpilih={s.nilai}
                        onTambah={(n) => ubahSyarat(i, j, (x) => ({ ...x, nilai: [...new Set([...x.nilai, n])] }))} />
                    </div>
                    <button type="button" aria-label={t("filter.hapusSyarat")} title={t("filter.hapusSyarat")} className="btn btn-sekunder px-2 py-1.5"
                      onClick={() => ubahKelompok(i, (k) => ({ ...k, dan: k.dan.filter((_, x) => x !== j) }))}>
                      <LuX aria-hidden="true" />
                    </button>
                  </div>
                </div>
              );
            })}

            <button type="button" className="btn-tautan text-sm text-utama inline-flex items-center gap-1"
              onClick={() => ubahKelompok(i, (k) => ({ ...k, dan: [...k.dan, syaratBaru()] }))}>
              <LuPlus aria-hidden="true" /> {t("filter.tambahSyaratDan")}
            </button>
          </div>
        </div>
      ))}

      {kolom.length > 0 && (
        <button type="button" className="btn btn-sekunder text-sm inline-flex items-center gap-1"
          onClick={() => kirim([...atau, { label: null, dan: [syaratBaru()] }])}>
          <LuPlus aria-hidden="true" /> {atau.length ? t("filter.tambahKelompokAtau") : t("filter.tambahKelompok")}
        </button>
      )}
    </fieldset>
  );
}

/**
 * Kotak ketik + daftar saran (pola combobox ARIA). Untuk "sama dengan", hanya nilai yang ada di data
 * yang bisa dipilih — ketikan dicocokkan tahan salah ketik, singkatan, dan kamus sinonim. Untuk
 * "mengandung", Enter memakai ketikan apa adanya; saran tetap bisa dipilih dengan panah/klik.
 */
function KotakNilai({ pilihan, operator, terpilih, onTambah }) {
  const { t } = useTranslation();
  const idDaftar = useId();
  const inputRef = useRef(null);
  const [ketik, setKetik] = useState("");
  const [buka, setBuka] = useState(false);
  const [sorot, setSorot] = useState(-1);
  const [galat, setGalat] = useState("");

  const sisa = pilihan.nilai.filter((n) => !terpilih.includes(n));
  const saran = cariNilai(ketik, sisa, pilihan.sinonim);
  const hanyaDariData = operator === "sama" && pilihan.nilai.length > 0;
  const tampil = buka && saran.length > 0;
  // "sama dengan": saran teratas langsung tersorot, Enter memilihnya
  const aktif = sorot >= 0 ? sorot : hanyaDariData && ketik.trim() ? 0 : -1;

  const pakai = (n) => {
    onTambah(n);
    setKetik("");
    setSorot(-1);
    setGalat("");
    inputRef.current?.focus();
  };

  const tambah = () => {
    const teks = ketik.trim();
    if (aktif >= 0 && saran[aktif]) return pakai(saran[aktif].nilai);
    if (!teks) return undefined;
    if (hanyaDariData) {
      const persis = pilihan.nilai.find((n) => normal(n) === normal(teks));
      if (persis) return pakai(persis);
      setGalat(t("filter.nilaiTidakAda", { nilai: teks }));
      return undefined;
    }
    return pakai(teks);
  };

  const onKeyDown = (e) => {
    if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      e.preventDefault();
      setBuka(true);
      if (!saran.length) return;
      const arah = e.key === "ArrowDown" ? 1 : -1;
      setSorot((aktif + arah + saran.length) % saran.length);
    } else if (e.key === "Enter") {
      e.preventDefault();
      tambah();
    } else if (e.key === "Escape" && tampil) {
      e.preventDefault();
      setBuka(false);
    }
  };

  return (
    <div className="relative">
      <div className="flex gap-1">
        <input ref={inputRef} value={ketik} aria-label={t("filter.tambahNilai")} role="combobox" autoComplete="off"
          aria-expanded={tampil} aria-controls={idDaftar} aria-autocomplete="list"
          aria-activedescendant={tampil && aktif >= 0 ? `${idDaftar}-${aktif}` : undefined}
          placeholder={operator === "sama" ? t("filter.pilihNilai") : t("filter.ketikPotongan")}
          onChange={(e) => {
            setKetik(e.target.value);
            setBuka(true);
            setSorot(-1);
            setGalat("");
          }}
          onFocus={() => setBuka(true)}
          onBlur={() => setBuka(false)}
          onKeyDown={onKeyDown}
          className="isian flex-1 text-sm" />
        <button type="button" onClick={tambah} className="btn btn-sekunder px-2 py-1.5 text-sm">{t("filter.tambah")}</button>
      </div>
      <ul id={idDaftar} role="listbox" aria-label={t("filter.saranNilai")} hidden={!tampil}
        className="absolute left-0 right-0 top-full z-20 mt-1 max-h-64 overflow-y-auto rounded-xl border border-garis bg-kartu py-1 shadow-lg">
        {saran.map((s, k) => (
          <li key={s.nilai} id={`${idDaftar}-${k}`} role="option" aria-selected={k === aktif}
            onMouseDown={(e) => {
              e.preventDefault();
              pakai(s.nilai);
            }}
            onMouseEnter={() => setSorot(k)}
            className={`cursor-pointer px-3 py-1.5 text-sm ${k === aktif ? "bg-utama-muda text-utama" : "text-teks"}`}>
            {s.nilai}
            {s.lewat && <span className="block text-xs text-redup">{t("filter.lewatSinonim", { frasa: s.lewat })}</span>}
          </li>
        ))}
      </ul>
      {galat && <p className="mt-1 text-xs text-bahaya" role="alert">{galat}</p>}
    </div>
  );
}
