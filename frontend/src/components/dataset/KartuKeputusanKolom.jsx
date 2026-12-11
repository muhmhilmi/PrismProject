import { useTranslation } from "react-i18next";
import { LuArrowRight, LuCircleCheck, LuCircleDashed, LuLink } from "react-icons/lu";
import KlasifikasiBadge from "../KlasifikasiBadge";
import { KATEGORI_KOLOM } from "../../utils/kategoriKolom";
import { kolomLengkap } from "../../utils/keputusanImpor";

const KLASIFIKASI = ["umum", "pribadi", "sensitif"];
const TIPE_DATA = ["teks", "tanggal", "angka"];
const AKSI = ["kolom_baru", "alias", "abaikan"];

// Satu header yang belum dikenal: jadikan kolom baru, samakan dengan kolom yang ada, atau abaikan
// (FR-041). idAwalan membedakan header berposisi sama di sheet berbeda.
export default function KartuKeputusanKolom({ header, keputusan: k, onUbah, pilihanAlias, masterKolom, sibuk, idAwalan = "" }) {
  const { t } = useTranslation();
  const siap = kolomLengkap(k);
  const id = (nama) => `${nama}-${idAwalan}${header.posisi}`;
  const labelKecil = "block text-xs font-semibold text-redup mb-1";

  // Sensitivitas kolom hasil keputusan; kolom yang diabaikan tidak punya tingkat
  const klasifikasi = k.aksi === "kolom_baru"
    ? k.klasifikasi
    : k.aksi === "alias" ? masterKolom.find((m) => m.id === Number(k.master_kolom_id))?.klasifikasi ?? null : null;

  // v4: saran "mirip dengan …" dari server; hanya ditawarkan, tidak pernah diterapkan sendiri
  const saran = header.saran_kolom && pilihanAlias.some((m) => m.id === header.saran_kolom.id) ? header.saran_kolom : null;
  const saranDipakai = saran && k.aksi === "alias" && Number(k.master_kolom_id) === saran.id;

  return (
    <fieldset disabled={sibuk} className="kartu p-4 md:p-5">
      <legend className="sr-only">{header.header_asli}</legend>
      <div className="grid grid-cols-1 lg:grid-cols-[1fr_auto_1fr_auto] gap-4 lg:items-center">
        <p className="font-semibold text-tinta break-words">{header.header_asli}</p>
        <LuArrowRight aria-hidden="true" className="hidden lg:block text-xl text-utama" />
        <div>
          <label htmlFor={id("aksi")} className="sr-only">{t("pemetaan.tindakan")}</label>
          <select id={id("aksi")} value={k.aksi} className="isian text-sm" onChange={(e) => onUbah({ aksi: e.target.value })}>
            <option value="">{t("pemetaan.pilihTindakan")}</option>
            {AKSI.map((aksi) => <option key={aksi} value={aksi}>{t(`pemetaan.aksi.${aksi}`)}</option>)}
          </select>
        </div>
        <div className="flex flex-wrap items-center gap-2 lg:justify-end">
          {klasifikasi && <KlasifikasiBadge klasifikasi={klasifikasi} />}
          <span className={`lencana ${siap ? "bg-sukses-muda text-sukses" : "bg-peringatan-muda text-peringatan"}`}>
            {siap ? <LuCircleCheck aria-hidden="true" /> : <LuCircleDashed aria-hidden="true" />}
            {t(siap ? "pemetaan.siap" : "pemetaan.belum")}
          </span>
        </div>
      </div>

      {saran && !saranDipakai && (
        <div className="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg bg-utama-muda/60 px-3 py-2 text-sm">
          <LuLink aria-hidden="true" className="shrink-0 text-utama" />
          <span className="min-w-0 flex-1 text-tinta">{t("pemetaan.saranMirip", { nama: saran.nama, skor: saran.skor })}</span>
          <button type="button" className="btn btn-sekunder btn-kecil" aria-label={t("pemetaan.samakanDengan", { header: header.header_asli, nama: saran.nama })}
            onClick={() => onUbah({ aksi: "alias", master_kolom_id: String(saran.id) })}>
            {t("pemetaan.samakan")}
          </button>
        </div>
      )}

      {k.aksi === "kolom_baru" && (
        <div className="grid grid-cols-1 md:grid-cols-3 gap-3 mt-4 border-t border-garis pt-4">
          <div className="md:col-span-3">
            <label htmlFor={id("nama")} className={labelKecil}>{t("pemetaan.namaResmi")}</label>
            <input id={id("nama")} value={k.nama} maxLength={255} className="isian text-sm" onChange={(e) => onUbah({ nama: e.target.value })} />
          </div>
          <div>
            <label htmlFor={id("klasifikasi")} className={labelKecil}>{t("pemetaan.klasifikasi")}</label>
            <select id={id("klasifikasi")} value={k.klasifikasi} className="isian text-sm" onChange={(e) => onUbah({ klasifikasi: e.target.value })}>
              {KLASIFIKASI.map((v) => <option key={v} value={v}>{t(`klasifikasi.${v}`)}</option>)}
            </select>
            {/* FR-110: saran dari nama header; default tetap sensitif (BR-023) */}
            {header.saran_klasifikasi && (
              <p className="text-xs text-redup mt-1">{t("pemetaan.saranKlasifikasi", { klasifikasi: t(`klasifikasi.${header.saran_klasifikasi}`) })}</p>
            )}
          </div>
          <div>
            <label htmlFor={id("tipe")} className={labelKecil}>{t("pemetaan.tipeData")}</label>
            <select id={id("tipe")} value={k.tipe_data} className="isian text-sm" onChange={(e) => onUbah({ tipe_data: e.target.value })}>
              {TIPE_DATA.map((v) => <option key={v} value={v}>{t(`tipeData.${v}`)}</option>)}
            </select>
          </div>
          <div>
            <label htmlFor={id("kategori")} className={labelKecil}>{t("pemetaan.kategori")}</label>
            <select id={id("kategori")} value={k.kategori} className="isian text-sm" onChange={(e) => onUbah({ kategori: e.target.value })}>
              {KATEGORI_KOLOM.map((v) => <option key={v} value={v}>{t(`kategoriKolom.${v}`)}</option>)}
            </select>
          </div>
        </div>
      )}

      {k.aksi === "alias" && (
        <div className="mt-4 border-t border-garis pt-4">
          <label htmlFor={id("alias")} className={labelKecil}>{t("pemetaan.kolomLama")}</label>
          <select id={id("alias")} value={k.master_kolom_id} className="isian text-sm" onChange={(e) => onUbah({ master_kolom_id: e.target.value })}>
            <option value="">{t("pemetaan.pilihKolom")}</option>
            {pilihanAlias.map((m) => <option key={m.id} value={m.id}>{m.nama}</option>)}
          </select>
        </div>
      )}
    </fieldset>
  );
}
