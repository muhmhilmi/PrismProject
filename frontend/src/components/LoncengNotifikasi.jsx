import { useCallback, useEffect, useRef, useState } from "react";
import { Link } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { LuBell } from "react-icons/lu";
import { notifikasiAPI } from "../services/notifikasiAPI";
import { waktuRelatif } from "../utils/format";
import { teksNotifikasi } from "../utils/notifikasi";

const INTERVAL_MS = 60_000;

// Lonceng notifikasi in-app di header. Diperbarui berkala; tanpa email/push.
export default function LoncengNotifikasi() {
  const { t, i18n } = useTranslation();
  const [buka, setBuka] = useState(false);
  const [data, setData] = useState({ data: [], jumlah_belum_dibaca: 0 });
  // Waktu acuan "x menit lalu" diambil saat data dimuat, bukan saat render
  const [sekarang, setSekarang] = useState(0);
  const wadah = useRef(null);

  const muat = useCallback(() => {
    notifikasiAPI.fetchAll({ per_page: 10 }).then((hasil) => {
      setData(hasil);
      setSekarang(Date.now());
    }).catch(() => {});
  }, []);

  useEffect(() => {
    muat();
    const jeda = setInterval(muat, INTERVAL_MS);
    return () => clearInterval(jeda);
  }, [muat]);

  // Tutup saat klik di luar atau Escape
  useEffect(() => {
    if (!buka) return undefined;
    const klik = (e) => !wadah.current?.contains(e.target) && setBuka(false);
    const tombol = (e) => e.key === "Escape" && setBuka(false);
    document.addEventListener("mousedown", klik);
    document.addEventListener("keydown", tombol);
    return () => {
      document.removeEventListener("mousedown", klik);
      document.removeEventListener("keydown", tombol);
    };
  }, [buka]);

  const baca = async (n) => {
    setBuka(false);
    if (!n.dibaca_pada) {
      await notifikasiAPI.baca(n.id).catch(() => {});
      muat();
    }
  };

  const bacaSemua = async () => {
    await notifikasiAPI.bacaSemua().catch(() => {});
    muat();
  };

  const jumlah = data.jumlah_belum_dibaca;

  return (
    <div className="relative" ref={wadah}>
      <button type="button" onClick={() => setBuka((b) => !b)} aria-expanded={buka} aria-haspopup="true"
        aria-label={jumlah ? t("notifikasi.labelBelumDibaca", { jumlah }) : t("notifikasi.label")}
        className="relative flex h-9 w-9 items-center justify-center rounded-full text-tinta hover:bg-latar focus-visible:outline-2 focus-visible:outline-utama">
        <LuBell aria-hidden="true" className="text-lg" />
        {jumlah > 0 && (
          <span aria-hidden="true" className="absolute -right-0.5 -top-0.5 min-w-4 rounded-full bg-bahaya-tombol px-1 text-[10px] font-bold leading-4 text-white">
            {jumlah > 9 ? "9+" : jumlah}
          </span>
        )}
      </button>

      {buka && (
        <div className="absolute right-0 z-40 mt-2 w-96 max-w-[90vw] rounded-xl border border-garis bg-kartu shadow-melayang">
          <div className="flex items-center justify-between border-b border-garis px-4 py-2">
            <p className="text-sm font-bold text-tinta">{t("notifikasi.judul")}</p>
            {jumlah > 0 && (
              <button type="button" onClick={bacaSemua} className="btn-tautan text-xs text-utama">{t("notifikasi.bacaSemua")}</button>
            )}
          </div>
          {data.data.length === 0 ? (
            <p className="px-4 py-6 text-center text-sm text-redup">{t("notifikasi.kosong")}</p>
          ) : (
            <ul className="max-h-96 divide-y divide-garis overflow-y-auto">
              {data.data.map((n) => (
                <li key={n.id}>
                  <Link to={n.tautan ?? "#"} onClick={() => baca(n)}
                    className={`block px-4 py-3 text-sm hover:bg-latar ${n.dibaca_pada ? "text-redup" : "text-tinta font-medium"}`}>
                    {!n.dibaca_pada && <span className="sr-only">{t("notifikasi.baru")}: </span>}
                    {teksNotifikasi(n, t, i18n.language)}
                    <span className="mt-0.5 block text-xs text-redup font-normal">{waktuRelatif(n.created_at, i18n.language, sekarang)}</span>
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </div>
  );
}
