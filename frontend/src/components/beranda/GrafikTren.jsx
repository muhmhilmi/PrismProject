import { useTranslation } from "react-i18next";
import { LuTrendingUp } from "react-icons/lu";
import { formatAngka } from "../../utils/format";

const namaBulan = (ym, bahasa) =>
  new Date(`${ym}-15T00:00:00`).toLocaleDateString(bahasa === "en" ? "en-US" : "id-ID", { month: "short" });

// Grafik batang unduhan per bulan, digambar sebagai balok 3D. Bulan berjalan disorot; angka tertulis
// di atas setiap balok agar tidak perlu menebak skala. Balok "tumbuh" sekali saat dashboard dibuka.
export default function GrafikTren({ tren }) {
  const { t, i18n } = useTranslation();
  const bahasa = i18n.language;
  if (!tren?.length) return null;
  const maks = Math.max(1, ...tren.map((x) => x.jumlah));
  const ringkasan = tren.map((x) => `${namaBulan(x.bulan, bahasa)} ${x.jumlah}`).join(", ");

  return (
    <section className="kartu p-6" aria-labelledby="judul-tren">
      <div className="flex items-start justify-between gap-4">
        <div>
          <h3 id="judul-tren" className="font-bold text-tinta">{t("beranda.tren.judul")}</h3>
          <p className="mt-0.5 text-sm text-redup">{t("beranda.tren.penjelasan")}</p>
        </div>
        <span aria-hidden="true" className="ikon-timbul">
          <LuTrendingUp />
        </span>
      </div>
      <div role="img" aria-label={t("beranda.tren.ringkasan", { daftar: ringkasan })} className="mt-6 flex h-44 items-end gap-3 border-b border-garis pr-3 sm:gap-5">
        {tren.map((x, i) => {
          const terakhir = i === tren.length - 1;
          return (
            <div key={x.bulan} className="flex h-full flex-1 flex-col items-center justify-end gap-1.5">
              <span className={`angka text-xs font-semibold ${terakhir ? "text-tinta" : "text-redup"}`}>{formatAngka(x.jumlah, bahasa)}</span>
              {/* Balok 3D: muka depan + atap + sisi; bulan berjalan berwarna utama */}
              <div className="balok mr-2.5 w-[calc(100%-0.625rem)] max-w-11 origin-bottom animate-[tumbuh_700ms_var(--ease-keluar)_both]"
                style={{ height: `${Math.max(3, (x.jumlah / maks) * 82)}%`, animationDelay: `${120 + i * 60}ms`, "--warna-balok": terakhir ? "var(--color-utama)" : "color-mix(in srgb, var(--color-cyan) 45%, var(--color-kartu))" }} />
              <span className={`text-xs ${terakhir ? "font-semibold text-tinta" : "text-redup"}`}>{namaBulan(x.bulan, bahasa)}</span>
            </div>
          );
        })}
      </div>
    </section>
  );
}
