import { useEffect, useMemo, useState } from "react";
import { useTranslation } from "react-i18next";
import { LuArrowRight, LuCircleCheck, LuCircleDashed, LuCircleMinus, LuLink, LuSearch, LuSheet } from "react-icons/lu";
import { kolomAPI } from "../../services/kolomAPI";
import { lembarAPI } from "../../services/lembarAPI";
import { getErrorMessage } from "../../services/api";
import AlertBox from "../AlertBox";
import KlasifikasiBadge from "../KlasifikasiBadge";
import KartuKeputusanKolom from "./KartuKeputusanKolom";
import { keputusanAwal, kolomKeApi, kolomLengkap, sheetAwal, sheetKeApi, sheetLengkap } from "../../utils/keputusanImpor";
import { formatAngka } from "../../utils/format";

const AKSI_SHEET = ["lembar_baru", "alias", "abaikan"];
const CONTOH_HEADER = 15;

const headerBaruDari = (sheet) => sheet.pemetaan.filter((p) => p.status_pemetaan === "baru");
const perluKeputusan = (sheet) => sheet.status_pemetaan === "baru" || (sheet.status_pemetaan === "dikenal" && headerBaruDari(sheet).length > 0);

// Tahap 2 untuk file berisi banyak sheet (v3): setiap sheet adalah satu jenis data. Sheet yang
// dikenali dari namanya langsung dipakai; sheet baru diputuskan (jenis data baru / sama dengan
// yang ada / lewati); judul kolom baru di sheet yang dikenal tetap diputuskan satu per satu.
export default function TahapBanyakSheet({ dataset, sibuk, mengimpor, onImpor, onKembali }) {
  const { t, i18n } = useTranslation();
  const sheets = dataset.lembar;

  const [keputusanSheet, setKeputusanSheet] = useState(() =>
    Object.fromEntries(sheets.filter((s) => s.status_pemetaan === "baru").map((s) => [s.posisi, sheetAwal(s)])));
  const [keputusanKolom, setKeputusanKolom] = useState(() =>
    Object.fromEntries(sheets.filter((s) => s.status_pemetaan === "dikenal").map((s) => [s.posisi, Object.fromEntries(headerBaruDari(s).map((h) => [h.posisi, keputusanAwal(h)]))])));
  const [aktif, setAktif] = useState(() => (sheets.find(perluKeputusan) ?? sheets[0]).posisi);
  const [cari, setCari] = useState("");
  const [masterKolom, setMasterKolom] = useState([]);
  const [daftarLembar, setDaftarLembar] = useState([]);
  const [errorMuat, setErrorMuat] = useState("");

  useEffect(() => {
    let hidup = true;
    Promise.all([kolomAPI.fetchAll(), lembarAPI.fetchAll()])
      .then(([kolom, lembar]) => {
        if (!hidup) return;
        setMasterKolom(kolom.filter((k) => k.is_active));
        setDaftarLembar(lembar.filter((l) => l.is_active));
      })
      .catch((err) => hidup && setErrorMuat(getErrorMessage(err)));
    return () => {
      hidup = false;
    };
  }, []);

  const selesai = (sheet) => {
    if (sheet.status_pemetaan === "baru") return sheetLengkap(keputusanSheet[sheet.posisi]);
    if (sheet.status_pemetaan === "dikenal") return headerBaruDari(sheet).every((h) => kolomLengkap(keputusanKolom[sheet.posisi][h.posisi]));
    return true;
  };
  const perlu = sheets.filter(perluKeputusan);
  const jumlahSelesai = perlu.filter(selesai).length;

  // Satu jenis data hanya boleh satu sheet. v5: data pokok pegawai tidak wajib (mis. file LHKPN saja),
  // tetapi minimal satu sheet harus diimpor
  const utama = daftarLembar.find((l) => l.is_utama);
  const lembarDipakai = (kecuali) => new Set([
    ...sheets.filter((s) => s.lembar && s.status_pemetaan !== "baru").map((s) => s.lembar.id),
    ...Object.entries(keputusanSheet).filter(([pos, k]) => Number(pos) !== kecuali && k.aksi === "alias" && k.lembar_id !== "").map(([, k]) => Number(k.lembar_id)),
  ]);
  const adaPokok = sheets.some((s) => s.status_pemetaan === "dikenal" && s.lembar?.is_utama)
    || Object.values(keputusanSheet).some((k) => k.aksi === "alias" && utama && Number(k.lembar_id) === utama.id);

  const adaDiimpor = sheets.some((s) => s.status_pemetaan === "dikenal")
    || Object.values(keputusanSheet).some((k) => k.aksi && k.aksi !== "abaikan");
  const semuaSiap = perlu.every(selesai) && adaDiimpor;

  const handleImpor = () => {
    const kolom = sheets.filter((s) => s.status_pemetaan === "dikenal").flatMap((s) =>
      headerBaruDari(s).map((h) => kolomKeApi(h.posisi, keputusanKolom[s.posisi][h.posisi], s.posisi)));
    const lembar = sheets.filter((s) => s.status_pemetaan === "baru").map((s) => sheetKeApi(s.posisi, keputusanSheet[s.posisi]));
    onImpor(kolom, lembar);
  };

  const kata = cari.trim().toLowerCase();
  const tampil = useMemo(
    () => (kata ? sheets.filter((s) => `${s.nama_sheet} ${s.lembar?.nama ?? ""}`.toLowerCase().includes(kata)) : sheets),
    [sheets, kata],
  );
  const sheetAktif = sheets.find((s) => s.posisi === aktif);
  const berikutnya = perlu.find((s) => s.posisi !== aktif && !selesai(s));
  const angka = (n) => formatAngka(n, i18n.language);

  const keterangan = (sheet) => {
    const k = keputusanSheet[sheet.posisi];
    if (sheet.status_pemetaan === "abaikan") return t("banyakSheet.keadaan.kosong");
    if (sheet.status_pemetaan === "nonaktif") return t("banyakSheet.keadaan.nonaktif", { nama: sheet.lembar?.nama });
    if (sheet.status_pemetaan === "baru") {
      if (k.aksi === "lembar_baru") return t("banyakSheet.keadaan.lembarBaru", { nama: k.nama.trim() || sheet.nama_sheet });
      if (k.aksi === "alias" && k.lembar_id !== "") return t("banyakSheet.keadaan.alias", { nama: daftarLembar.find((l) => l.id === Number(k.lembar_id))?.nama ?? "" });
      if (k.aksi === "abaikan") return t("banyakSheet.keadaan.dilewati");
      return t("banyakSheet.keadaan.perluKeputusan");
    }
    const baru = headerBaruDari(sheet).length;
    if (baru > 0 && !selesai(sheet)) return t("banyakSheet.keadaan.kolomBaru", { count: baru, nama: sheet.lembar.nama });
    // Nama sheet sama dengan jenis datanya: cukup "Dikenali"
    return sheet.lembar.nama.trim().toLowerCase() === sheet.nama_sheet.trim().toLowerCase() ? t("banyakSheet.keadaan.dikenal") : sheet.lembar.nama;
  };

  const ikon = (sheet) => {
    if (["abaikan", "nonaktif"].includes(sheet.status_pemetaan) || keputusanSheet[sheet.posisi]?.aksi === "abaikan") {
      return <LuCircleMinus aria-hidden="true" className="shrink-0 text-redup" />;
    }
    return selesai(sheet)
      ? <LuCircleCheck aria-hidden="true" className="shrink-0 text-sukses" />
      : <LuCircleDashed aria-hidden="true" className="shrink-0 text-peringatan" />;
  };

  const panelSheetBaru = (sheet) => {
    const k = keputusanSheet[sheet.posisi];
    const ubah = (perubahan) => setKeputusanSheet((semua) => ({ ...semua, [sheet.posisi]: { ...semua[sheet.posisi], ...perubahan } }));
    const dipakai = lembarDipakai(sheet.posisi);
    const header = sheet.pemetaan.map((p) => p.header_asli);
    const tanpaNip = !header.some((h) => /\bnip\b/i.test(h));
    // v4: saran jenis data yang namanya mirip; Admin yang memutuskan
    const saran = sheet.saran_lembar && !dipakai.has(sheet.saran_lembar.id) ? sheet.saran_lembar : null;
    const saranDipakai = saran && k.aksi === "alias" && Number(k.lembar_id) === saran.id;

    return (
      <div className="space-y-5">
        <p className="text-redup">{t("banyakSheet.baru.penjelasan")}</p>
        <div>
          <p className="text-sm font-semibold text-tinta">{t("banyakSheet.baru.judulKolom", { count: header.length })}</p>
          <ul className="mt-2 flex flex-wrap gap-1.5">
            {header.slice(0, CONTOH_HEADER).map((h, i) => (
              <li key={`${h}-${i}`} className="rounded-full bg-utama-muda px-2.5 py-0.5 text-xs text-tinta">{h}</li>
            ))}
            {header.length > CONTOH_HEADER && <li className="px-1 text-xs text-redup">{t("banyakSheet.baru.lainnya", { jumlah: header.length - CONTOH_HEADER })}</li>}
          </ul>
        </div>

        {saran && !saranDipakai && (
          <div className="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-kartu border border-utama/40 bg-utama-muda/60 px-4 py-3 text-sm">
            <LuLink aria-hidden="true" className="shrink-0 text-utama" />
            <span className="min-w-0 flex-1 text-tinta">{t("banyakSheet.baru.saranMirip", { nama: saran.nama, skor: saran.skor })}</span>
            <button type="button" disabled={sibuk} className="btn btn-sekunder btn-kecil" onClick={() => ubah({ aksi: "alias", lembar_id: String(saran.id) })}>
              {t("banyakSheet.baru.samakan", { nama: saran.nama })}
            </button>
          </div>
        )}

        <fieldset disabled={sibuk} className="space-y-2">
          <legend className="mb-2 font-semibold text-tinta">{t("banyakSheet.baru.pertanyaan")}</legend>
          {AKSI_SHEET.map((aksi) => (
            <div key={aksi} className={`rounded-kartu border p-4 transition-colors ${k.aksi === aksi ? "border-utama bg-utama-muda/60" : "border-garis"}`}>
              <label className="flex cursor-pointer items-start gap-3">
                <input type="radio" name={`aksi-sheet-${sheet.posisi}`} value={aksi} checked={k.aksi === aksi} onChange={() => ubah({ aksi })} className="mt-1 accent-utama" />
                <span>
                  <span className="block font-semibold text-tinta">{t(`banyakSheet.aksi.${aksi}.judul`)}</span>
                  <span className="block text-sm text-redup">{t(`banyakSheet.aksi.${aksi}.arti`)}</span>
                </span>
              </label>
              {k.aksi === "lembar_baru" && aksi === "lembar_baru" && (
                <div className="mt-3 pl-7">
                  <label htmlFor={`nama-sheet-${sheet.posisi}`} className="block text-xs font-semibold text-redup mb-1">{t("banyakSheet.baru.namaJenis")}</label>
                  <input id={`nama-sheet-${sheet.posisi}`} value={k.nama} maxLength={150} className="isian text-sm" onChange={(e) => ubah({ nama: e.target.value })} />
                  {tanpaNip && <p className="mt-2 text-xs text-peringatan">{t("banyakSheet.baru.tanpaNip")}</p>}
                </div>
              )}
              {k.aksi === "alias" && aksi === "alias" && (
                <div className="mt-3 pl-7">
                  <label htmlFor={`lembar-sheet-${sheet.posisi}`} className="block text-xs font-semibold text-redup mb-1">{t("banyakSheet.baru.jenisAda")}</label>
                  <select id={`lembar-sheet-${sheet.posisi}`} value={k.lembar_id} className="isian text-sm" onChange={(e) => ubah({ lembar_id: e.target.value })}>
                    <option value="">{t("banyakSheet.baru.pilihJenis")}</option>
                    {daftarLembar.filter((l) => !dipakai.has(l.id)).map((l) => <option key={l.id} value={l.id}>{l.nama}</option>)}
                  </select>
                </div>
              )}
            </div>
          ))}
        </fieldset>
      </div>
    );
  };

  const panelSheetDikenal = (sheet) => {
    const baru = headerBaruDari(sheet);
    const lain = sheet.pemetaan.filter((p) => p.status_pemetaan !== "baru");
    const dikenal = sheet.pemetaan.filter((p) => p.status_pemetaan === "dikenal").length;
    const pilihan = keputusanKolom[sheet.posisi];
    const ubah = (posisi, perubahan) => setKeputusanKolom((semua) => ({
      ...semua, [sheet.posisi]: { ...semua[sheet.posisi], [posisi]: { ...semua[sheet.posisi][posisi], ...perubahan } },
    }));
    // Alias hanya ke kolom jenis data sheet ini yang belum dipakai header lain
    const terpakai = new Set(sheet.pemetaan.map((p) => p.master_kolom?.id).filter(Boolean));
    const kolomJenis = masterKolom.filter((m) => m.lembar_id === sheet.lembar.id);
    const pilihanAlias = (posisi) => {
      const dipilihLain = new Set(Object.entries(pilihan).filter(([pos, k]) => Number(pos) !== posisi && k.aksi === "alias" && k.master_kolom_id !== "").map(([, k]) => Number(k.master_kolom_id)));
      return kolomJenis.filter((m) => !terpakai.has(m.id) && !dipilihLain.has(m.id));
    };

    return (
      <div className="space-y-4">
        <p className="text-redup">
          {t("banyakSheet.dikenal.sebagai", { nama: sheet.lembar.nama })}{" "}
          {t("pemetaan.dikenali", { dikenal, total: sheet.pemetaan.length })}
        </p>
        {sheet.kolom_hilang.length > 0 && (
          <AlertBox type="warning">{t("pemetaan.hilang", { jumlah: sheet.kolom_hilang.length, kolom: sheet.kolom_hilang.map((k) => k.nama).join(", ") })}</AlertBox>
        )}
        {baru.length > 0 && (
          <div className="space-y-3">
            <p className="font-semibold text-tinta">{t("banyakSheet.dikenal.kolomBaru", { count: baru.length })}</p>
            {baru.map((h) => (
              <KartuKeputusanKolom key={h.posisi} header={h} keputusan={pilihan[h.posisi]} sibuk={sibuk} idAwalan={`${sheet.posisi}-`}
                masterKolom={masterKolom} pilihanAlias={pilihanAlias(h.posisi)} onUbah={(perubahan) => ubah(h.posisi, perubahan)} />
            ))}
          </div>
        )}
        {lain.length > 0 && (
          <details className="rounded-kartu border border-garis p-4">
            <summary className="cursor-pointer font-semibold text-tinta">{t("pemetaan.lihatDikenali", { jumlah: lain.length })}</summary>
            <ul className="mt-3 max-h-80 overflow-y-auto divide-y divide-garis text-sm">
              {lain.map((p) => (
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
      </div>
    );
  };

  return (
    <div className="space-y-6">
      <div>
        <h2 className="text-2xl font-semibold">{t("banyakSheet.judul", { count: sheets.length })}</h2>
        <p className="mt-1 text-redup">
          {perlu.length > 0 ? t("banyakSheet.ringkas", { count: perlu.length }) : t("banyakSheet.semuaDikenal")}
        </p>
      </div>

      {errorMuat && <AlertBox type="error">{errorMuat}</AlertBox>}

      <div className="grid gap-4 lg:grid-cols-[18rem_1fr] lg:items-start">
        <nav aria-label={t("banyakSheet.daftar")} className="kartu p-3 lg:sticky lg:top-4">
          {sheets.length > 8 && (
            <label className="relative mb-2 block">
              <span className="sr-only">{t("banyakSheet.cari")}</span>
              <LuSearch aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-redup" />
              <input type="search" value={cari} onChange={(e) => setCari(e.target.value)} placeholder={t("banyakSheet.cari")} className="isian pl-9 text-sm" />
            </label>
          )}
          <ul className="max-h-72 space-y-1 overflow-y-auto lg:max-h-[32rem]">
            {tampil.map((s) => (
              <li key={s.posisi}>
                <button type="button" onClick={() => setAktif(s.posisi)} aria-current={s.posisi === aktif ? "true" : undefined}
                  className={`flex w-full items-start gap-2.5 rounded-isian px-3 py-2 text-left transition-colors ${s.posisi === aktif ? "bg-utama-muda" : "hover:bg-latar"}`}>
                  <span className="mt-0.5">{ikon(s)}</span>
                  <span className="min-w-0">
                    <span className="block truncate font-medium text-tinta">{s.nama_sheet}</span>
                    <span className="block truncate text-xs text-redup">{keterangan(s)}</span>
                  </span>
                </button>
              </li>
            ))}
          </ul>
        </nav>

        {sheetAktif && (
          <section aria-labelledby="judul-sheet-aktif" className="kartu space-y-5 p-5 md:p-6">
            <div className="flex items-start gap-3">
              <span aria-hidden="true" className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-utama-muda text-xl text-utama"><LuSheet /></span>
              <div className="min-w-0">
                <h3 id="judul-sheet-aktif" className="break-words text-xl font-semibold text-tinta">{sheetAktif.nama_sheet}</h3>
                <p className="text-sm text-redup">{t("banyakSheet.posisi", { ke: sheetAktif.posisi, kolom: angka(sheetAktif.jumlah_kolom) })}</p>
              </div>
            </div>

            {sheetAktif.status_pemetaan === "baru" && panelSheetBaru(sheetAktif)}
            {sheetAktif.status_pemetaan === "dikenal" && panelSheetDikenal(sheetAktif)}
            {sheetAktif.status_pemetaan === "nonaktif" && <AlertBox type="info">{t("banyakSheet.nonaktif", { nama: sheetAktif.lembar?.nama })}</AlertBox>}
            {sheetAktif.status_pemetaan === "abaikan" && <AlertBox type="info">{t("banyakSheet.kosong")}</AlertBox>}

            {berikutnya && (
              <div className="flex justify-end border-t border-garis pt-4">
                <button type="button" onClick={() => setAktif(berikutnya.posisi)} className="btn btn-sekunder btn-kecil">
                  {t("banyakSheet.berikutnya", { nama: berikutnya.nama_sheet })} <LuArrowRight aria-hidden="true" />
                </button>
              </div>
            )}
          </section>
        )}
      </div>

      {perlu.every(selesai) && !adaDiimpor && <AlertBox type="warning">{t("banyakSheet.tidakAdaDiimpor")}</AlertBox>}
      {adaDiimpor && !adaPokok && utama && <AlertBox type="info">{t("banyakSheet.tanpaPokok", { nama: utama.nama })}</AlertBox>}

      <p className="text-xs text-redup">{t("banyakSheet.kebijakan")}</p>

      <div className="flex flex-wrap items-center justify-end gap-3">
        <div className="mr-auto min-w-48 flex-1" aria-live="polite">
          {mengimpor ? (
            <p className="text-sm text-redup">{t("pemetaan.mengimpor")}</p>
          ) : perlu.length > 0 && (
            <>
              <p className="text-sm text-redup">{t("banyakSheet.kemajuan", { selesai: jumlahSelesai, total: perlu.length })}</p>
              <div className="mt-1 h-1.5 max-w-xs overflow-hidden rounded-full bg-garis" aria-hidden="true">
                <div className="h-full rounded-full bg-utama transition-all duration-300" style={{ width: `${(jumlahSelesai / perlu.length) * 100}%` }} />
              </div>
            </>
          )}
        </div>
        <button type="button" onClick={onKembali} disabled={sibuk} className="btn btn-sekunder">{t("tahapUnggah.kembali")}</button>
        <button type="button" onClick={handleImpor} disabled={sibuk || !semuaSiap} className="btn btn-utama">
          {mengimpor ? t("umum.memproses") : t("banyakSheet.impor")}
        </button>
      </div>
    </div>
  );
}
