import { useState } from "react";
import { Link, useOutletContext } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { LuChevronDown, LuLifeBuoy, LuSearch } from "react-icons/lu";
import HeaderHalaman from "../components/HeaderHalaman";
import { kunciPanduan, TAUTAN_PANDUAN } from "../utils/panduan";
import { useToast } from "../utils/toast";

// Istilah yang ditampilkan di daftar, urut sesuai seberapa sering ditemui peran tersebut
const ISTILAH = {
  pic_divisi: ["masaBerlaku", "pernyataan", "samarkan", "kolom", "klasifikasi", "batasan", "permintaan", "dataPegawai", "pic"],
  admin_hr: ["dataPegawai", "jenisData", "terbit", "otomatis", "sekali", "kolom", "klasifikasi", "batasan", "samarkan", "permintaan", "saranMirip", "pernyataan", "masaBerlaku", "takBiasa", "jejak", "pic"],
  pimpinan: ["dataPegawai", "terbit", "takBiasa", "jejak", "pernyataan", "masaBerlaku", "otomatis", "sekali", "klasifikasi", "permintaan", "pic"],
};

// Pusat bantuan untuk pengguna awam: cara pakai per peran, arti istilah, dan tanya-jawab.
export default function Bantuan() {
  const { user } = useOutletContext();
  const { t } = useTranslation();
  const toast = useToast();
  const [cari, setCari] = useState("");
  const peran = user.role;

  const langkah = t(`beranda.panduan.${peran}`, { returnObjects: true });
  const tanya = t(`bantuan.tanya.${peran}`, { returnObjects: true });
  const kata = cari.trim().toLowerCase();
  const istilah = (ISTILAH[peran] ?? []).filter((k) =>
    !kata || `${t(`istilah.${k}.judul`)} ${t(`istilah.${k}.arti`)}`.toLowerCase().includes(kata));

  const tampilkanPanduan = () => {
    try {
      window.localStorage.removeItem(kunciPanduan(peran));
    } catch {
      // abaikan
    }
    toast({ jenis: "sukses", judul: t("bantuan.panduanDitampilkan") });
  };

  return (
    <div className="mx-auto w-full max-w-4xl space-y-8">
      <HeaderHalaman judul={t("bantuan.judul")} penjelasan={t("bantuan.penjelasan")} />

      {Array.isArray(langkah) && (
        <section aria-labelledby="judul-cara" className="kartu p-6 sm:p-8">
          <h3 id="judul-cara" className="text-xl font-bold text-tinta">{t("bantuan.caraPakai", { peran: t(`peran.${peran}`) })}</h3>
          <ol className="mt-6 space-y-5">
            {langkah.map((l, i) => (
              <li key={l.judul} className="flex gap-4">
                <span aria-hidden="true" className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-utama text-sm font-bold text-di-utama">{i + 1}</span>
                <div>
                  <p className="font-semibold text-tinta">{l.judul}</p>
                  <p className="mt-0.5 text-redup">{l.isi}</p>
                  {TAUTAN_PANDUAN[peran]?.[i] && <Link to={TAUTAN_PANDUAN[peran][i]} className="mt-1 inline-block btn-tautan text-sm text-utama">{l.tombol}</Link>}
                </div>
              </li>
            ))}
          </ol>
          <button type="button" onClick={tampilkanPanduan} className="btn btn-sekunder btn-kecil mt-6">{t("bantuan.tampilkanPanduan")}</button>
        </section>
      )}

      <section aria-labelledby="judul-istilah" className="space-y-4">
        <div className="flex flex-wrap items-end justify-between gap-3">
          <h3 id="judul-istilah" className="text-xl font-bold text-tinta">{t("bantuan.istilahJudul")}</h3>
          <label className="relative w-full max-w-xs">
            <span className="sr-only">{t("bantuan.istilahCari")}</span>
            <LuSearch aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-redup" />
            <input type="search" value={cari} onChange={(e) => setCari(e.target.value)} placeholder={t("bantuan.istilahCari")} className="isian pl-9" />
          </label>
        </div>
        {istilah.length === 0 ? (
          <p className="text-redup">{t("bantuan.istilahKosong")}</p>
        ) : (
          <dl className="grid gap-3 sm:grid-cols-2">
            {istilah.map((k) => (
              <div key={k} className="kartu p-5">
                <dt className="font-semibold text-tinta">{t(`istilah.${k}.judul`)}</dt>
                <dd className="mt-1 text-sm leading-relaxed text-redup">{t(`istilah.${k}.arti`)}</dd>
              </div>
            ))}
          </dl>
        )}
      </section>

      {Array.isArray(tanya) && (
        <section aria-labelledby="judul-tanya" className="space-y-3">
          <h3 id="judul-tanya" className="text-xl font-bold text-tinta">{t("bantuan.tanyaJudul")}</h3>
          {tanya.map((x) => (
            <details key={x.tanya} className="kartu group">
              <summary className="flex cursor-pointer list-none items-center justify-between gap-4 rounded-kartu px-5 py-4 font-semibold text-tinta focus-visible:outline-2 focus-visible:outline-cyan [&::-webkit-details-marker]:hidden">
                {x.tanya}
                <LuChevronDown aria-hidden="true" className="shrink-0 text-redup transition-transform duration-200 group-open:rotate-180" />
              </summary>
              <p className="border-t border-garis px-5 py-4 leading-relaxed text-redup">{x.jawab}</p>
            </details>
          ))}
        </section>
      )}

      <section className="kartu flex items-start gap-4 p-6">
        <span aria-hidden="true" className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-aksen text-xl text-di-aksen">
          <LuLifeBuoy />
        </span>
        <div>
          <h3 className="font-bold text-tinta">{t("bantuan.kontakJudul")}</h3>
          <p className="mt-1 text-redup">{t("bantuan.kontakIsi")}</p>
        </div>
      </section>
    </div>
  );
}
