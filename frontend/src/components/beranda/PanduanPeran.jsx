import { useState } from "react";
import { Link } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { LuChevronDown, LuSparkles } from "react-icons/lu";
import { kunciPanduan, TAUTAN_PANDUAN } from "../../utils/panduan";

const tersembunyi = (peran) => {
  try {
    return window.localStorage.getItem(kunciPanduan(peran)) === "1";
  } catch {
    return false;
  }
};

// "Mulai dari sini": langkah utama tiap peran, berurutan. Terbuka saat pertama kali,
// bisa disembunyikan (diingat per browser) dan dibuka lagi kapan saja.
export default function PanduanPeran({ peran }) {
  const { t } = useTranslation();
  const [buka, setBuka] = useState(() => !tersembunyi(peran));
  const langkah = t(`beranda.panduan.${peran}`, { returnObjects: true });
  if (!Array.isArray(langkah)) return null;

  const ubah = () => {
    setBuka((b) => {
      try {
        window.localStorage.setItem(kunciPanduan(peran), b ? "1" : "0");
      } catch {
        // abaikan: pilihan berlaku sampai halaman dimuat ulang
      }
      return !b;
    });
  };

  return (
    <section className="kartu overflow-hidden" aria-labelledby="judul-panduan">
      <div className="flex flex-wrap items-center justify-between gap-3 px-6 py-4">
        <div className="flex items-center gap-3">
          <span aria-hidden="true" className="flex h-10 w-10 items-center justify-center rounded-xl bg-aksen text-lg text-di-aksen">
            <LuSparkles />
          </span>
          <div>
            <h3 id="judul-panduan" className="font-bold text-tinta">{t("beranda.panduan.judul")}</h3>
            {buka && <p className="text-sm text-redup">{t("beranda.panduan.penjelasan")}</p>}
          </div>
        </div>
        <button type="button" onClick={ubah} aria-expanded={buka} className="btn btn-sekunder btn-kecil">
          {buka ? t("beranda.panduan.sembunyikan") : t("beranda.panduan.tampilkan")}
          <LuChevronDown aria-hidden="true" className={`transition-transform duration-200 ${buka ? "rotate-180" : ""}`} />
        </button>
      </div>
      {buka && (
        <ol className={`grid gap-px border-t border-garis bg-garis sm:grid-cols-2 animate-muncul ${langkah.length === 3 ? "xl:grid-cols-3" : "xl:grid-cols-4"}`}>
          {langkah.map((l, i) => (
            <li key={l.judul} className="flex flex-col bg-kartu p-5">
              <span className="flex items-center gap-2 text-sm font-semibold text-utama">
                <span aria-hidden="true" className="flex h-7 w-7 items-center justify-center rounded-full bg-utama text-sm font-bold text-di-utama">{i + 1}</span>
                <span className="sr-only">{t("beranda.panduan.langkah", { nomor: i + 1 })}:</span>
              </span>
              <p className="mt-3 font-semibold text-tinta">{l.judul}</p>
              <p className="mt-1 flex-1 text-sm leading-relaxed text-redup">{l.isi}</p>
              {TAUTAN_PANDUAN[peran]?.[i] && (
                <Link to={TAUTAN_PANDUAN[peran][i]} className="mt-4 self-start btn-tautan text-sm text-utama">{l.tombol}</Link>
              )}
            </li>
          ))}
        </ol>
      )}
    </section>
  );
}
