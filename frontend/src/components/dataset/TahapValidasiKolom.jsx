import { useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { kolomAPI } from "../../services/kolomAPI";
import { getErrorMessage } from "../../services/api";
import AlertBox from "../AlertBox";
import KlasifikasiBadge from "../KlasifikasiBadge";
import KartuKeputusanKolom from "./KartuKeputusanKolom";
import TahapBanyakSheet from "./TahapBanyakSheet";
import { perluPerSheet } from "../../utils/keputusanImpor";
import { keputusanAwal, kolomKeApi, kolomLengkap } from "../../utils/keputusanImpor";

// Tahap 2 unggah dataset (SCR-11, FR-041): Admin HR memutuskan setiap kolom yang belum dikenal,
// lalu mengimpor. Kembali membatalkan draft, karena backend tidak punya aksi mundur.
// v3: file berisi lebih dari satu sheet diputuskan per sheet (TahapBanyakSheet).
// v5: begitu juga file satu sheet yang bukan data pokok (mis. LHKPN) atau belum dikenal.
export default function TahapValidasiKolom(props) {
  if (perluPerSheet(props.dataset)) return <TahapBanyakSheet {...props} />;
  return <TahapSatuSheet {...props} />;
}

function TahapSatuSheet({ dataset, sibuk, mengimpor, onImpor, onKembali }) {
  const { t } = useTranslation();
  const lembarId = dataset.lembar?.[0]?.lembar?.id;

  const headerBaru = dataset.pemetaan.filter((p) => p.status_pemetaan === "baru");
  const headerLain = dataset.pemetaan.filter((p) => p.status_pemetaan !== "baru");
  const jumlahDikenal = dataset.pemetaan.filter((p) => p.status_pemetaan === "dikenal").length;

  const [keputusan, setKeputusan] = useState(() => Object.fromEntries(headerBaru.map((h) => [h.posisi, keputusanAwal(h)])));
  const [masterKolom, setMasterKolom] = useState([]);
  const [errorKolom, setErrorKolom] = useState("");
  const perluKolom = headerBaru.length > 0;

  // Pilihan "alias dari kolom yang ada" butuh daftar Master Kolom aktif
  useEffect(() => {
    if (!perluKolom) return undefined;
    let aktif = true;
    kolomAPI
      .fetchAll()
      .then((data) => aktif && setMasterKolom(data.filter((k) => k.is_active && (!lembarId || !k.lembar_id || k.lembar_id === lembarId))))
      .catch((err) => aktif && setErrorKolom(getErrorMessage(err)));
    return () => {
      aktif = false;
    };
  }, [perluKolom, lembarId]);

  const ubah = (posisi, perubahan) => setKeputusan((k) => ({ ...k, [posisi]: { ...k[posisi], ...perubahan } }));

  // Kolom yang sudah dipakai header lain di file ini tidak bisa dipilih lagi (AC-041-3)
  const terpakaiFile = new Set(dataset.pemetaan.map((p) => p.master_kolom?.id).filter(Boolean));
  const pilihanAlias = (posisi) => {
    const dipilihLain = new Set(
      Object.entries(keputusan)
        .filter(([pos, k]) => Number(pos) !== posisi && k.aksi === "alias" && k.master_kolom_id !== "")
        .map(([, k]) => Number(k.master_kolom_id))
    );
    return masterKolom.filter((k) => !terpakaiFile.has(k.id) && !dipilihLain.has(k.id));
  };

  const semuaLengkap = headerBaru.every((h) => kolomLengkap(keputusan[h.posisi]));
  const handleImpor = () => onImpor(headerBaru.map((h) => kolomKeApi(h.posisi, keputusan[h.posisi])));

  const kartuKeputusan = (header) => (
    <KartuKeputusanKolom key={header.posisi} header={header} keputusan={keputusan[header.posisi]} sibuk={sibuk}
      masterKolom={masterKolom} pilihanAlias={pilihanAlias(header.posisi)} onUbah={(perubahan) => ubah(header.posisi, perubahan)} />
  );

  return (
    <div className="space-y-6">
      <h2 className="text-2xl font-semibold">
        {t("pemetaan.dikenali", { dikenal: jumlahDikenal, total: dataset.pemetaan.length })}
        {perluKolom && ` · ${t("pemetaan.perluTinjauan", { jumlah: headerBaru.length })}`}
      </h2>

      {errorKolom && <AlertBox type="error">{errorKolom}</AlertBox>}

      {dataset.kolom_hilang.length > 0 && (
        <AlertBox type="warning">
          {t("pemetaan.hilang", { jumlah: dataset.kolom_hilang.length, kolom: dataset.kolom_hilang.map((k) => k.nama).join(", ") })}
        </AlertBox>
      )}

      {perluKolom && <div className="space-y-3">{headerBaru.map(kartuKeputusan)}</div>}

      {headerLain.length > 0 && (
        <details className="kartu p-4">
          <summary className="cursor-pointer font-semibold text-tinta">{t("pemetaan.lihatDikenali", { jumlah: headerLain.length })}</summary>
          <ul className="mt-3 max-h-96 overflow-y-auto divide-y divide-garis text-sm">
            {headerLain.map((p) => (
              <li key={p.posisi} className="flex flex-wrap items-center justify-between gap-2 py-2">
                <span className="text-tinta">{p.header_asli}</span>
                {p.master_kolom && p.status_pemetaan === "dikenal"
                  ? <KlasifikasiBadge klasifikasi={p.master_kolom.klasifikasi} />
                  : <span className="text-xs text-redup">{t(`pemetaan.status.${p.status_pemetaan}`)}</span>}
              </li>
            ))}
          </ul>
        </details>
      )}

      <p className="text-xs text-redup">{t("pemetaan.kebijakan")}</p>

      <div className="flex items-center justify-end gap-3">
        {mengimpor && <p className="mr-auto text-sm text-redup" aria-live="polite">{t("pemetaan.mengimpor")}</p>}
        <button type="button" onClick={onKembali} disabled={sibuk} className="btn btn-sekunder">{t("tahapUnggah.kembali")}</button>
        <button type="button" onClick={handleImpor} disabled={sibuk || !semuaLengkap} className="btn btn-utama">
          {mengimpor ? t("umum.memproses") : t("tahapUnggah.lanjut")}
        </button>
      </div>
    </div>
  );
}
