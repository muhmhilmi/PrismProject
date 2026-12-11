import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { IoClose } from "react-icons/io5";
import { LuCircleAlert, LuCircleCheck, LuInfo } from "react-icons/lu";
import { KonteksToast } from "../utils/toast";

// Pemberitahuan singkat setelah tindakan berhasil/gagal ("Akses disimpan", "File terunduh").
// Muncul di pojok bawah, hilang sendiri setelah beberapa detik (berhenti saat disorot),
// dan dibacakan pembaca layar lewat aria-live. Dipakai lewat useToast() dari utils/toast.js.

const GAYA = {
  sukses: { ikon: LuCircleCheck, warna: "text-sukses", garis: "bg-sukses" },
  galat: { ikon: LuCircleAlert, warna: "text-bahaya", garis: "bg-bahaya" },
  info: { ikon: LuInfo, warna: "text-info", garis: "bg-info" },
};

function ItemToast({ toast, onTutup }) {
  const { t } = useTranslation();
  const timer = useRef(null);
  const { ikon: Ikon, warna, garis } = GAYA[toast.jenis] ?? GAYA.info;

  const mulai = useCallback(() => {
    timer.current = setTimeout(() => onTutup(toast.id), toast.durasi);
  }, [onTutup, toast.id, toast.durasi]);
  const jeda = () => clearTimeout(timer.current);

  useEffect(() => {
    mulai();
    return jeda;
  }, [mulai]);

  return (
    <li onMouseEnter={jeda} onMouseLeave={mulai} onFocus={jeda} onBlur={mulai}
      className="pointer-events-auto relative flex w-full items-start gap-3 overflow-hidden rounded-2xl border border-garis bg-kartu py-3.5 pl-5 pr-3 shadow-melayang animate-toast">
      <span aria-hidden="true" className={`absolute inset-y-0 left-0 w-1.5 ${garis}`} />
      <Ikon aria-hidden="true" className={`mt-0.5 shrink-0 text-xl ${warna}`} />
      <div className="min-w-0 flex-1">
        <p className="font-semibold text-tinta">{toast.judul}</p>
        {toast.pesan && <p className="mt-0.5 text-sm text-redup">{toast.pesan}</p>}
      </div>
      <button type="button" onClick={() => onTutup(toast.id)} aria-label={t("umum.tutup")}
        className="rounded-lg p-1 text-redup transition-colors hover:bg-utama-muda hover:text-tinta focus-visible:outline-2 focus-visible:outline-cyan">
        <IoClose aria-hidden="true" className="text-lg" />
      </button>
    </li>
  );
}

export function PenyediaToast({ children }) {
  const [daftar, setDaftar] = useState([]);
  const urut = useRef(0);

  const tutup = useCallback((id) => setDaftar((d) => d.filter((x) => x.id !== id)), []);
  const tampilkan = useCallback(({ jenis = "sukses", judul, pesan, durasi = 5000 }) => {
    urut.current += 1;
    const id = urut.current;
    // Paling banyak 3 sekaligus agar tidak menutupi konten
    setDaftar((d) => [...d.slice(-2), { id, jenis, judul, pesan, durasi }]);
  }, []);
  const nilai = useMemo(() => tampilkan, [tampilkan]);

  return (
    <KonteksToast.Provider value={nilai}>
      {children}
      <ol aria-live="polite" aria-relevant="additions"
        className="pointer-events-none fixed inset-x-4 bottom-4 z-[60] flex flex-col items-end gap-2 sm:left-auto sm:right-6 sm:bottom-6 sm:w-96">
        {daftar.map((x) => <ItemToast key={x.id} toast={x} onTutup={tutup} />)}
      </ol>
    </KonteksToast.Provider>
  );
}
