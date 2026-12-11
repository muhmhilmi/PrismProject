import { useTranslation } from "react-i18next";
import { LuCheck, LuPlus, LuTriangleAlert, LuWandSparkles } from "react-icons/lu";

// Skor kecocokan sebagai meter kecil; angka tetap tertulis agar tidak hanya dibaca dari warna/panjang
function Skor({ nilai }) {
  const warna = nilai >= 85 ? "bg-sukses" : nilai >= 70 ? "bg-utama" : "bg-peringatan";
  return (
    <span className="inline-flex items-center gap-1.5 text-xs tabular-nums text-redup">
      <span className="relative h-1.5 w-10 overflow-hidden rounded-full bg-garis" aria-hidden="true">
        <span className={`absolute inset-y-0 left-0 rounded-full ${warna}`} style={{ width: `${nilai}%` }} />
      </span>
      {nilai}%
    </span>
  );
}

/**
 * Saran pencocokan untuk Admin HR (v4): tiap frasa yang ditulis PIC → kolom/syarat yang mirip.
 * Kolom bisa langsung dicentang/dilepas (masuk ke daftar kolom keputusan di bawah); syarat terbaik
 * sudah mengisi editor syarat baris. Semuanya saran — keputusan tetap di tangan Admin HR.
 */
export default function SaranPencocokan({ saran, namaKolom, bisaUbah, kolomTerpilih, onUbahKolom }) {
  const { t } = useTranslation();
  const terpilih = new Set(kolomTerpilih);
  const ubah = (id) => onUbahKolom(terpilih.has(id) ? kolomTerpilih.filter((x) => x !== id) : [...kolomTerpilih, id]);
  if (saran.kolom.length === 0 && saran.syarat.length === 0) return null;

  return (
    <section className="kartu kartu-angkat p-5 space-y-5" aria-labelledby="judul-saran">
      <div className="flex items-start gap-3">
        <span className="ikon-timbul" aria-hidden="true"><LuWandSparkles /></span>
        <div>
          <h3 id="judul-saran" className="font-bold text-tinta">{t("permintaan.saranJudul")}</h3>
          <p className="text-sm text-redup">{t("permintaan.saranPenjelasan")}</p>
        </div>
      </div>

      {saran.kolom.length > 0 && (
        <div className="space-y-2">
          <h4 className="text-sm font-semibold text-tinta">{t("permintaan.dataDiminta")}</h4>
          <ul className="divide-y divide-garis rounded-xl border border-garis">
            {saran.kolom.map((f) => (
              <li key={f.teks} className="grid gap-2 p-3 md:grid-cols-[minmax(8rem,14rem)_1fr] md:items-center">
                <p className="font-medium text-tinta">“{f.teks}”</p>
                {f.kandidat.length === 0 ? (
                  <p className="flex items-center gap-1.5 text-sm text-peringatan"><LuTriangleAlert aria-hidden="true" />{t("permintaan.kolomTakDitemukan")}</p>
                ) : (
                  <ul className="flex flex-wrap gap-2">
                    {f.kandidat.map((k) => {
                      const aktif = terpilih.has(k.id);
                      return (
                        <li key={k.id}>
                          <button type="button" disabled={!bisaUbah} aria-pressed={aktif} onClick={() => ubah(k.id)}
                            className={`kandidat ${aktif ? "kandidat-aktif" : ""}`}>
                            {aktif ? <LuCheck aria-hidden="true" /> : <LuPlus aria-hidden="true" />}
                            <span className="text-left">
                              <span className="block font-medium">{k.nama}</span>
                              {k.lembar && <span className="block text-[11px] text-redup">{k.lembar}</span>}
                            </span>
                            <Skor nilai={k.skor} />
                          </button>
                        </li>
                      );
                    })}
                  </ul>
                )}
              </li>
            ))}
          </ul>
        </div>
      )}

      {saran.syarat.length > 0 && (
        <div className="space-y-2">
          <h4 className="text-sm font-semibold text-tinta">{t("permintaan.kriteria")}</h4>
          <ul className="divide-y divide-garis rounded-xl border border-garis">
            {saran.syarat.map((k) => (
              <li key={k.teks} className="grid gap-2 p-3 md:grid-cols-[minmax(8rem,14rem)_1fr] md:items-center">
                <p className="font-medium text-tinta">“{k.teks}”</p>
                <div className="space-y-1 text-sm">
                  {k.syarat.length === 0 ? (
                    <p className="flex items-center gap-1.5 text-peringatan"><LuTriangleAlert aria-hidden="true" />{t("permintaan.syaratTakDitemukan")}</p>
                  ) : (
                    <p className="flex flex-wrap items-center gap-x-1.5 gap-y-1">
                      {k.syarat.map((s, i) => (
                        <span key={i} className="inline-flex items-center gap-1.5">
                          {i > 0 && <strong className="text-utama">{t("filter.dan")}</strong>}
                          <span>{namaKolom(s.kolom)} {t(`filter.op.${s.operator}`)} <strong>{s.nilai.join(" / ")}</strong></span>
                          <Skor nilai={s.skor} />
                        </span>
                      ))}
                    </p>
                  )}
                  {k.tak_terpetakan.length > 0 && k.syarat.length > 0 && (
                    <p className="text-xs text-peringatan">{t("permintaan.kataTakTerpetakan", { kata: k.tak_terpetakan.join(", ") })}</p>
                  )}
                </div>
              </li>
            ))}
          </ul>
          <p className="text-xs text-redup">{t("permintaan.syaratSudahDiisi")}</p>
        </div>
      )}
    </section>
  );
}
