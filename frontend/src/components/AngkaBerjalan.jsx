import { useEffect, useState } from "react";
import { useTranslation } from "react-i18next";

const kurangiGerak = () =>
  typeof window.matchMedia !== "function" || window.matchMedia("(prefers-reduced-motion: reduce)").matches;

// Angka statistik yang naik dari 0 saat pertama tampil (±0,7 detik), agar mata tertuju ke angka penting.
// Tanpa animasi bila pengguna memilih "kurangi gerakan" (dan di lingkungan tanpa matchMedia, mis. test).
export default function AngkaBerjalan({ nilai, durasi = 700 }) {
  const { i18n } = useTranslation();
  const target = Number(nilai) || 0;
  const [gerak] = useState(() => !kurangiGerak());
  const [tampil, setTampil] = useState(0);

  useEffect(() => {
    if (!gerak) return undefined;
    let bingkai;
    const awal = performance.now();
    const langkah = (sekarang) => {
      const p = Math.min(1, (sekarang - awal) / durasi);
      setTampil(Math.round(target * (1 - (1 - p) ** 3)));
      if (p < 1) bingkai = requestAnimationFrame(langkah);
    };
    bingkai = requestAnimationFrame(langkah);
    return () => cancelAnimationFrame(bingkai);
  }, [gerak, target, durasi]);

  return <span className="angka">{(gerak ? tampil : target).toLocaleString(i18n.language === "en" ? "en-US" : "id-ID")}</span>;
}
