import { useTranslation } from "react-i18next";

// Saat memuat, tampilkan kerangka bentuk konten (bukan sekadar putaran) agar halaman terasa cepat
// dan tidak "melompat" ketika data datang. bentuk: "daftar" (bawaan) | "kartu".
export default function LoadingSpinner({ text, bentuk = "daftar" }) {
  const { t } = useTranslation();

  return (
    <div role="status" className="p-6">
      {bentuk === "kartu" ? (
        <div aria-hidden="true" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          {[0, 1, 2, 3].map((i) => (
            <div key={i} className="kartu space-y-3 p-5">
              <div className="kerangka h-3 w-1/2" />
              <div className="kerangka h-7 w-2/3" />
              <div className="kerangka h-3 w-5/6" />
            </div>
          ))}
        </div>
      ) : (
        <div aria-hidden="true" className="space-y-4">
          {[88, 72, 80].map((lebar, i) => (
            <div key={i} className="flex items-center gap-4">
              <div className="kerangka h-10 w-10 shrink-0 rounded-xl" />
              <div className="flex-1 space-y-2">
                <div className="kerangka h-3.5" style={{ width: `${lebar}%` }} />
                <div className="kerangka h-3 w-2/5" />
              </div>
            </div>
          ))}
        </div>
      )}
      <p className="mt-4 text-center text-sm text-redup">{text ?? t("umum.memuat")}</p>
    </div>
  );
}
