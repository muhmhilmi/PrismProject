import { useEffect, useId, useState } from "react";
import { LuCheck, LuCircle } from "react-icons/lu";
import { useTranslation } from "react-i18next";
import { dataSayaAPI } from "../services/dataSayaAPI";
import { pernyataanAPI } from "../services/pernyataanAPI";
import { getErrorDetail } from "../services/api";
import { useToast } from "../utils/toast";
import AlertBox from "./AlertBox";
import CentangSukses from "./CentangSukses";
import Istilah from "./Istilah";
import { kelompokLembar } from "../utils/kategoriKolom";
import KlasifikasiBadge from "./KlasifikasiBadge";
import LoadingSpinner from "./LoadingSpinner";
import Modal from "./Modal";
import PengaturanUnduhan from "./PengaturanUnduhan";
import PesanError from "./PesanError";
import { filterLengkap } from "../utils/filterBaris";
import { formatAngka, formatPeriode } from "../utils/format";

const TUJUAN_MIN = 20;
const TUJUAN_MAKS = 500;

// Sama dengan aturan server (BR-053): 20–500 karakter setelah dirapikan, minimal 3 kata
// berbeda yang mengandung huruf, bukan karakter berulang. Dipecah agar pengguna tahu syarat mana yang kurang.
const periksaTujuan = (teks) => {
  const rapi = teks.trim().replace(/\s+/g, " ");
  const kata = new Set(rapi.toLowerCase().split(" ").filter((k) => /\p{L}/u.test(k)));
  const huruf = new Set(rapi.toLowerCase().replace(/\s/g, ""));
  return { panjang: rapi.length >= TUJUAN_MIN && rapi.length <= TUJUAN_MAKS, kata: kata.size >= 3 && huruf.size >= 4 };
};

// Judul langkah bernomor di dalam dialog (isinya memang berurutan)
function Langkah({ nomor, judul, id, children }) {
  return (
    <section aria-labelledby={id} className="relative pl-11">
      <span aria-hidden="true" className="absolute left-0 top-0 flex h-8 w-8 items-center justify-center rounded-full bg-utama text-sm font-bold text-di-utama">{nomor}</span>
      <h4 id={id} className="pt-1 font-semibold text-tinta">{judul}</h4>
      <div className="mt-3 space-y-3">{children}</div>
    </section>
  );
}

function Syarat({ ok, children }) {
  return (
    <li className={`flex items-center gap-1.5 ${ok ? "text-sukses" : "text-redup"}`}>
      {ok ? <LuCheck aria-hidden="true" /> : <LuCircle aria-hidden="true" className="text-[0.6rem]" />}
      {children}
    </li>
  );
}

// Pernyataan kerahasiaan & unduh (SCR-15, FR-061). Setiap unduhan — termasuk ulang —
// wajib menyetujui ulang dan mengetik tujuan; isian tidak pernah diisi otomatis.
// onSelesai(pesan) setelah file terunduh; onTidakAktif(pesan) bila akses sudah berakhir (410).
export default function PernyataanModal({ distribusiId, onClose, onSelesai, onTidakAktif }) {
  const { t, i18n } = useTranslation();
  const toast = useToast();
  const idLangkah = useId();
  // Nama file setelah berhasil → layar "File berhasil diunduh"
  const [berhasil, setBerhasil] = useState(null);
  const idTujuan = useId();
  const idSetuju = useId();
  const bahasa = i18n.language === "en" ? "en" : "id";

  const [template, setTemplate] = useState(null);
  const [detail, setDetail] = useState(null);
  const [gagalMuat, setGagalMuat] = useState(null);
  const [tujuan, setTujuan] = useState("");
  const [setuju, setSetuju] = useState(false);
  const [proses, setProses] = useState(false);
  const [error, setError] = useState(null);
  const [info, setInfo] = useState("");
  // v2 (FR-151): pilihan kolom/filter — opsional
  const [pengaturan, setPengaturan] = useState({ kolom: null, filter: null });

  // Teks pernyataan & kolom dimuat bersamaan
  useEffect(() => {
    let aktif = true;
    Promise.all([pernyataanAPI.aktif(), dataSayaAPI.fetchById(distribusiId)])
      .then(([teks, data]) => {
        if (!aktif) return;
        setTemplate(teks);
        setDetail(data);
      })
      .catch((err) => aktif && setGagalMuat(getErrorDetail(err)));
    return () => {
      aktif = false;
    };
  }, [distribusiId]);

  const handleUnduh = async () => {
    try {
      setProses(true);
      setError(null);
      setInfo("");
      const namaFile = await dataSayaAPI.unduh(distribusiId, {
        pernyataan_template_id: template.id,
        setuju: true,
        tujuan_penggunaan: tujuan,
        bahasa,
        ...(pengaturan.kolom ? { kolom: pengaturan.kolom } : {}),
        ...(filterLengkap(pengaturan.filter) ? { filter: filterLengkap(pengaturan.filter) } : {}),
      });
      // Isian tidak disimpan untuk unduhan berikutnya
      setTujuan("");
      setSetuju(false);
      setBerhasil(namaFile || "PRISM.xlsx");
      toast({ jenis: "sukses", judul: t("pernyataanModal.suksesJudul"), pesan: namaFile });
      onSelesai(t("pernyataanModal.berhasil"));
    } catch (err) {
      const galat = getErrorDetail(err);
      if (galat.code === "PERNYATAAN_BERUBAH") {
        // Admin baru menerbitkan versi baru: tampilkan teks terbaru, minta setuju ulang
        setSetuju(false);
        setInfo(t("pernyataanModal.diperbarui"));
        try {
          setTemplate(await pernyataanAPI.aktif());
        } catch (errMuat) {
          setError(getErrorDetail(errMuat));
        }
      } else if (err.response?.status === 410) {
        onTidakAktif(galat.pesan);
      } else {
        setError(galat);
      }
    } finally {
      setProses(false);
    }
  };

  const siap = template && detail;
  const syarat = periksaTujuan(tujuan);
  const bisaUnduh = siap && setuju && syarat.panjang && syarat.kata && !proses;
  const judul = detail
    ? t("pernyataanModal.judul", { judul: detail.dataset.judul, periode: formatPeriode(detail.dataset.periode, i18n.language) })
    : t("pernyataanModal.judulMemuat");

  return (
    <Modal
      open
      title={judul}
      onClose={onClose}
      busy={proses}
      footer={
        berhasil ? (
          <button type="button" onClick={onClose} className="btn btn-utama">{t("pernyataanModal.selesai")}</button>
        ) : siap && (
          <div className="flex w-full flex-col gap-3 sm:flex-row sm:items-center sm:justify-end">
            {!bisaUnduh && !proses && (
              <p className="text-xs text-redup sm:mr-auto">
                {t("pernyataanModal.belumLengkap")}{" "}
                {[!syarat.panjang && t("pernyataanModal.syaratPanjang", { min: TUJUAN_MIN }), !syarat.kata && t("pernyataanModal.syaratKata"),
                  !setuju && t("pernyataanModal.syaratCentang")].filter(Boolean).join(" · ")}
              </p>
            )}
            <div className="flex gap-2">
              <button type="button" onClick={onClose} disabled={proses}
                className="btn btn-sekunder">
                {t("umum.batal")}
              </button>
              <button type="button" onClick={handleUnduh} disabled={!bisaUnduh}
                className="btn btn-utama flex-1 sm:flex-none">
                {proses && <span aria-hidden="true" className="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />}
                {proses ? t("pernyataanModal.mengunduh") : t("pernyataanModal.tombol")}
              </button>
            </div>
          </div>
        )
      }
    >
      {berhasil && (
        <div role="status" className="flex flex-col items-center px-2 py-6 text-center">
          <CentangSukses />
          <h4 className="mt-5 text-xl font-bold text-tinta">{t("pernyataanModal.suksesJudul")}</h4>
          <p className="mt-2 max-w-md text-redup">{t("pernyataanModal.suksesIsi", { file: berhasil })}</p>
          <p className="mt-5 max-w-md rounded-xl bg-aksen/20 px-4 py-3 text-sm text-tinta">{t("pernyataanModal.suksesIngat")}</p>
        </div>
      )}
      {gagalMuat && <PesanError error={gagalMuat} />}
      {!gagalMuat && !siap && <LoadingSpinner text={t("pernyataanModal.memuat")} />}

      {siap && !berhasil && (
        <div className="space-y-7">
          {info && <AlertBox type="info">{info}</AlertBox>}
          {error && <PesanError error={error} />}

          <Langkah nomor={1} id={`${idLangkah}-1`} judul={t("pernyataanModal.langkah1")}>
            <p className="text-sm text-redup">
              {t("pernyataanModal.kolom", { jumlah: detail.kolom.length, baris: formatAngka(detail.jumlah_baris ?? 0, i18n.language) })}
              {" · "}<Istilah kunci="klasifikasi" />
            </p>
            {/* v3: file berisi satu sheet per jenis data */}
            <div className="max-h-40 space-y-2 overflow-y-auto">
              {kelompokLembar(detail.kolom).map((g) => (
                <div key={g.lembar ?? "-"}>
                  {g.lembar && <p className="mb-1 text-xs font-semibold text-tinta">{t("pernyataanModal.sheet", { nama: g.lembar })}</p>}
                  <ul className="flex flex-wrap gap-1.5" aria-label={g.lembar ? `${t("pernyataanModal.daftarKolom")} ${g.lembar}` : t("pernyataanModal.daftarKolom")}>
                    {g.kolom.map((k) => (
                      <li key={k.kode} className="flex items-center gap-1 rounded-full border border-garis bg-permukaan py-0.5 pl-2.5 pr-1 text-xs text-tinta">
                        {k.nama} <KlasifikasiBadge klasifikasi={k.klasifikasi} />
                      </li>
                    ))}
                  </ul>
                </div>
              ))}
            </div>
            {detail.kolom_tidak_tersedia.length > 0 && (
              <AlertBox type="info">
                {t("pernyataanModal.tidakTersedia", { kolom: detail.kolom_tidak_tersedia.map((k) => k.nama).join(", ") })}
              </AlertBox>
            )}
            {detail.filter_akses && (
              <p className="text-xs text-redup">{t("pernyataanModal.cakupan", { cakupan: detail.filter_akses })}</p>
            )}
            <PengaturanUnduhan distribusiId={distribusiId} detail={detail} nilai={pengaturan} onChange={setPengaturan} disabled={proses} />
          </Langkah>

          <Langkah nomor={2} id={`${idLangkah}-2`} judul={t("pernyataanModal.langkah2")}>
            <div>
              <label htmlFor={idTujuan} className="mb-1 block text-sm font-semibold text-tinta">{t("pernyataanModal.tujuan")}</label>
              {/* Tanpa nilai awal & tanpa autocomplete: tujuan diketik ulang setiap unduhan (BR-053) */}
              <textarea id={idTujuan} value={tujuan} onChange={(e) => setTujuan(e.target.value)} rows={3}
                maxLength={TUJUAN_MAKS} autoComplete="off" disabled={proses} aria-describedby={`${idTujuan}-bantuan`}
                placeholder={t("pernyataanModal.contohTujuan")} className="isian" />
              <div id={`${idTujuan}-bantuan`} className="mt-1 flex justify-between gap-2 text-xs">
                <ul className="flex flex-wrap gap-x-4 gap-y-1" aria-label={t("pernyataanModal.tujuanBantuan", { min: TUJUAN_MIN })}>
                  <Syarat ok={syarat.panjang}>{t("pernyataanModal.syaratPanjang", { min: TUJUAN_MIN })}</Syarat>
                  <Syarat ok={syarat.kata}>{t("pernyataanModal.syaratKata")}</Syarat>
                </ul>
                <span className="angka text-redup" aria-live="polite">{tujuan.length}/{TUJUAN_MAKS}</span>
              </div>
            </div>
          </Langkah>

          <Langkah nomor={3} id={`${idLangkah}-3`} judul={t("pernyataanModal.langkah3")}>
            <section aria-labelledby={`${idSetuju}-judul`}>
              <h5 id={`${idSetuju}-judul`} className="text-xs font-semibold text-redup">
                {t("pernyataanModal.pernyataan", { versi: template.versi })}
              </h5>
              <div className="mt-1 max-h-40 overflow-y-auto whitespace-pre-line rounded-xl border border-garis bg-permukaan p-4 text-sm leading-relaxed text-tinta" tabIndex={0}>
                {bahasa === "en" ? template.isi_en : template.isi_id}
              </div>
            </section>
            <label htmlFor={idSetuju}
              className={`flex cursor-pointer items-start gap-3 rounded-xl border p-3 text-sm transition-colors ${setuju ? "border-sukses/40 bg-sukses-muda text-tinta" : "border-garis text-tinta hover:bg-permukaan"}`}>
              <input id={idSetuju} type="checkbox" checked={setuju} onChange={(e) => setSetuju(e.target.checked)}
                disabled={proses} className="mt-0.5" />
              {t("pernyataanModal.setuju")}
            </label>
          </Langkah>
        </div>
      )}
    </Modal>
  );
}
