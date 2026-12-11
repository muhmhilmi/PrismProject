import { LuCircleAlert, LuCircleCheck, LuInfo, LuTriangleAlert } from "react-icons/lu";

// Pesan status di atas form/daftar. Ikon dekoratif; jenis pesan tetap terbaca dari teksnya.
const gaya = {
  success: { kelas: "bg-sukses-muda border-sukses/25 text-sukses", Ikon: LuCircleCheck },
  error: { kelas: "bg-bahaya-muda border-bahaya/25 text-bahaya", Ikon: LuCircleAlert },
  warning: { kelas: "bg-peringatan-muda border-peringatan/25 text-peringatan", Ikon: LuTriangleAlert },
  info: { kelas: "bg-info-muda border-info/25 text-info", Ikon: LuInfo },
};

export default function AlertBox({ type = "info", children }) {
  const { kelas, Ikon } = gaya[type] || gaya.info;

  return (
    <div role="alert" className={`mb-4 flex items-start gap-3 rounded-xl border px-4 py-3 text-sm animate-muncul ${kelas}`}>
      <Ikon aria-hidden="true" className="mt-0.5 shrink-0 text-base" />
      <div className="min-w-0 flex-1">{children}</div>
    </div>
  );
}
