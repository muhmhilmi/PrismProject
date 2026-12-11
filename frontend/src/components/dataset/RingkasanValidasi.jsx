import { useTranslation } from "react-i18next";
import AlertBox from "../AlertBox";
import { formatAngka } from "../../utils/format";

// Ringkasan hasil impor (SCR-11 bagian 3, FR-042). Temuan tidak menggagalkan impor (A-08);
// Admin HR memperbaiki file sumber bila perlu sebelum menerbitkan.
// catatan: hanya rincian temuan, dan tidak tampil bila tidak ada temuan (Tahap 3).
export default function RingkasanValidasi({ ringkasan, namaKolom, catatan = false }) {
  const { t, i18n } = useTranslation();

  if (!ringkasan) return null;

  const angka = (n) => formatAngka(n, i18n.language);
  const daftarBaris = (baris, jumlah) =>
    baris.length === 0 ? "" : `${baris.join(", ")}${jumlah > baris.length ? ` ${t("ringkasan.danLainnya", { jumlah: angka(jumlah - baris.length) })}` : ""}`;

  const tanggal = Object.entries(ringkasan.tanggal_tidak_valid ?? {});
  const presisi = Object.entries(ringkasan.angka_presisi_hilang ?? {});
  const adaTemuan = ringkasan.nip_kosong.jumlah > 0 || ringkasan.nip_duplikat.jumlah > 0 || tanggal.length > 0 || presisi.length > 0;

  if (catatan && !adaTemuan) return null;

  return (
    <section className="kartu p-6 space-y-4" aria-labelledby="judul-ringkasan">
      <h3 id="judul-ringkasan" className="text-xl font-semibold text-teks">{t(catatan ? "ringkasan.catatanVerifikasi" : "ringkasan.judul")}</h3>

      {!catatan && <dl className="grid grid-cols-2 md:grid-cols-4 gap-4">
        {[
          ["jumlahBaris", ringkasan.jumlah_baris],
          ["barisKosong", ringkasan.baris_kosong_dilewati],
          ["nipKosong", ringkasan.nip_kosong.jumlah],
          ["nipDuplikat", ringkasan.nip_duplikat.jumlah],
        ].map(([kunci, nilai]) => (
          <div key={kunci} className="bg-latar rounded-xl p-3">
            <dt className="text-xs text-redup">{t(`ringkasan.${kunci}`)}</dt>
            <dd className="text-2xl font-bold text-teks">{angka(nilai)}</dd>
          </div>
        ))}
      </dl>}

      {!adaTemuan && <AlertBox type="success">{t("ringkasan.tanpaTemuan")}</AlertBox>}

      {ringkasan.nip_kosong.jumlah > 0 && (
        <AlertBox type="warning">
          {t("ringkasan.nipKosongDi", { baris: daftarBaris(ringkasan.nip_kosong.baris, ringkasan.nip_kosong.jumlah) })}
        </AlertBox>
      )}

      {ringkasan.nip_duplikat.jumlah > 0 && (
        <AlertBox type="warning">
          <p>{t("ringkasan.nipDuplikatPenjelasan", { jumlah: angka(ringkasan.nip_duplikat.jumlah) })}</p>
          {/* Contoh NIP hanya dikirim server untuk Admin HR */}
          {ringkasan.nip_duplikat.contoh && (
            <ul className="list-disc list-inside mt-1">
              {ringkasan.nip_duplikat.contoh.map((c) => (
                <li key={c.nip}>{t("ringkasan.nipDiBaris", { nip: c.nip, baris: c.baris.join(", ") })}</li>
              ))}
            </ul>
          )}
        </AlertBox>
      )}

      {tanggal.length > 0 && (
        <AlertBox type="warning">
          <p>{t("ringkasan.tanggalPenjelasan")}</p>
          <ul className="list-disc list-inside mt-1">
            {tanggal.map(([kode, isi]) => (
              <li key={kode}>
                {t("ringkasan.kolomDiBaris", { kolom: namaKolom[kode] ?? kode, jumlah: angka(isi.jumlah), baris: daftarBaris(isi.baris, isi.jumlah) })}
              </li>
            ))}
          </ul>
        </AlertBox>
      )}

      {presisi.length > 0 && (
        <AlertBox type="warning">
          <p>{t("ringkasan.presisiPenjelasan")}</p>
          <ul className="list-disc list-inside mt-1">
            {presisi.map(([kode, jumlah]) => (
              <li key={kode}>{t("ringkasan.kolomJumlah", { kolom: namaKolom[kode] ?? kode, jumlah: angka(jumlah) })}</li>
            ))}
          </ul>
        </AlertBox>
      )}
    </section>
  );
}
