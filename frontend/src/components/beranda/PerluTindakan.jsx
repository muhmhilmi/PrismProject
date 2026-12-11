import { Link } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { LuCircleCheck, LuColumns3, LuInbox, LuSend, LuShieldAlert } from "react-icons/lu";

// Daftar hal yang menunggu tindakan, masing-masing dengan penjelasan singkat & satu tombol.
// item: { kunci, jumlah?, judul?, ke }. Bila kosong, tampilkan pesan "semua beres".
const IKON = { permintaan: LuInbox, anomali: LuShieldAlert, kolom: LuColumns3, terbit: LuSend };
const WARNA = {
  permintaan: "bg-info-muda text-info",
  anomali: "bg-peringatan-muda text-peringatan",
  kolom: "bg-utama-muda text-utama",
  terbit: "bg-aksen/40 text-tinta",
};

export default function PerluTindakan({ item, peran = "admin_hr" }) {
  const { t } = useTranslation();

  return (
    <section aria-labelledby="judul-tindakan" className="kartu p-6">
      {/* Pimpinan hanya memantau: judul & penjelasan disesuaikan */}
      <h3 id="judul-tindakan" className="font-bold text-tinta">{t(peran === "pimpinan" ? "beranda.tindakan.judulPimpinan" : "beranda.tindakan.judul")}</h3>
      {item.length === 0 ? (
        <p className="mt-3 flex items-center gap-2 text-sukses">
          <LuCircleCheck aria-hidden="true" className="text-lg" />
          {t("beranda.tindakan.beres")}
        </p>
      ) : (
        <ul className="mt-4 space-y-3">
          {item.map(({ kunci, jumlah, judul, ke }) => {
            const Ikon = IKON[kunci];
            return (
              <li key={kunci} className="flex flex-col gap-3 rounded-xl border border-garis bg-kartu p-4 shadow-[0_2px_0_var(--color-garis)] sm:flex-row sm:items-center">
                <span aria-hidden="true" className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-lg shadow-[inset_0_1px_0_rgb(255_255_255/0.5),0_2px_0_rgb(0_0_0/0.08)] ${WARNA[kunci]}`}>
                  <Ikon />
                </span>
                <div className="min-w-0 flex-1">
                  <p className="font-semibold text-tinta">{t(`beranda.tindakan.${kunci}.judul`, { jumlah, judul })}</p>
                  <p className="mt-0.5 text-sm text-redup">
                    {t(`beranda.tindakan.${kunci}.${peran === "pimpinan" ? "isiPimpinan" : "isi"}`, { defaultValue: t(`beranda.tindakan.${kunci}.isi`) })}
                  </p>
                </div>
                <Link to={ke} className="btn btn-sekunder btn-kecil self-start sm:self-center">
                  {t(`beranda.tindakan.${kunci}.${peran === "pimpinan" ? "tombolPimpinan" : "tombol"}`, { defaultValue: t(`beranda.tindakan.${kunci}.tombol`) })}
                </Link>
              </li>
            );
          })}
        </ul>
      )}
    </section>
  );
}
