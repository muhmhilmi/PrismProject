import { Link } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { LuBadgeCheck, LuClipboardCheck, LuColumns3, LuUsers } from "react-icons/lu";
import RingkasanValidasi from "./RingkasanValidasi";
import { formatAngka } from "../../utils/format";

const jumlahTemuan = (ringkasan) => {
  if (!ringkasan) return 0;
  const jumlahkan = (daftar) => daftar.reduce((total, n) => total + n, 0);
  return ringkasan.nip_kosong.jumlah + ringkasan.nip_duplikat.jumlah
    + jumlahkan(Object.values(ringkasan.tanggal_tidak_valid ?? {}).map((k) => k.jumlah))
    + jumlahkan(Object.values(ringkasan.angka_presisi_hilang ?? {}));
};

// Tahap 3 unggah dataset: angka hasil impor, catatan verifikasi, lalu terbitkan.
export default function TahapSelesai({ dataset, sudahTerbit, sibuk, namaKolom, onTerbitkan, onBatalkan, onLihatDetail }) {
  const { t, i18n } = useTranslation();
  const angka = (n) => formatAngka(n, i18n.language);

  // v3: semua sheet yang diimpor
  const semuaPemetaan = dataset.lembar?.length > 1 ? dataset.lembar.flatMap((s) => (s.lembar ? s.pemetaan : [])) : dataset.pemetaan;
  const terpetakan = semuaPemetaan.filter((p) => ["dikenal", "kolom_baru", "alias"].includes(p.status_pemetaan)).length;
  const kartu = [
    // v3: file banyak sheet — jumlah baris = pegawai di data pokok. v5: file tanpa data pokok = baris sheet acuan
    { kunci: dataset.lembar?.length > 1 && dataset.lembar.some((s) => s.lembar?.is_utama) ? "jumlahPegawai" : "jumlahBaris", nilai: dataset.jumlah_baris ?? 0, Ikon: LuUsers },
    { kunci: "kolomTerpetakan", nilai: terpetakan, Ikon: LuColumns3 },
    { kunci: "temuan", nilai: jumlahTemuan(dataset.ringkasan_validasi), Ikon: LuClipboardCheck },
  ];
  const keadaan = sudahTerbit ? "terbit" : "siap";

  return (
    <div className="space-y-6">
      <section className="kartu p-6 md:p-10 space-y-6">
        <div className="text-center">
          <span aria-hidden="true" className="mx-auto mb-4 flex h-20 w-20 items-center justify-center rounded-full bg-utama-muda text-tinta">
            <LuBadgeCheck className="text-4xl" />
          </span>
          <h2 className="text-3xl font-bold">{t(`selesaiUnggah.${keadaan}`, { jumlah: dataset.distribusi_dibuat ?? 0 })}</h2>
        </div>

        <dl className="grid grid-cols-1 md:grid-cols-3 gap-4">
          {kartu.map(({ kunci, nilai, Ikon }) => (
            <div key={kunci} className="relative flex min-h-20 flex-col-reverse justify-center rounded-kartu bg-utama-muda py-4 pl-20 pr-4">
              <dt className="text-sm text-teks">{t(`selesaiUnggah.${kunci}`)}</dt>
              <dd className="text-2xl font-bold text-tinta">
                <span aria-hidden="true" className="absolute left-4 top-1/2 flex h-12 w-12 -translate-y-1/2 items-center justify-center rounded-xl bg-kartu">
                  <Ikon className="text-xl" />
                </span>
                {angka(nilai)}
              </dd>
            </div>
          ))}
        </dl>

        <div className="flex flex-wrap justify-center gap-3">
          {sudahTerbit ? (
            <>
              <Link to="/pemberian-akses" className="btn btn-utama">{t("selesaiUnggah.aturAkses")}</Link>
              <button type="button" onClick={onLihatDetail} className="btn btn-sekunder">{t("selesaiUnggah.lihatDetail")}</button>
            </>
          ) : (
            <>
              <button type="button" onClick={onTerbitkan} disabled={sibuk} className="btn btn-utama">{t("detail.aksi.terbitkan")}</button>
              <button type="button" onClick={onBatalkan} disabled={sibuk} className="btn btn-sekunder">{t("detail.aksi.batalkan")}</button>
            </>
          )}
        </div>
      </section>

      <RingkasanValidasi ringkasan={dataset.ringkasan_validasi} namaKolom={namaKolom} catatan />
    </div>
  );
}
