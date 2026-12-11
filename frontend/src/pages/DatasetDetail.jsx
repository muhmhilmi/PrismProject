import { useEffect, useState } from "react";
import { Link, useLocation, useNavigate, useOutletContext, useParams } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { datasetAPI } from "../services/datasetAPI";
import { getErrorDetail, getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import ConfirmDialog from "../components/ConfirmDialog";
import DistribusiTabel from "../components/DistribusiTabel";
import PesanError from "../components/PesanError";
import LoadingSpinner from "../components/LoadingSpinner";
import StatusBadge from "../components/StatusBadge";
import PemetaanKolom from "../components/dataset/PemetaanKolom";
import PenandaTahap from "../components/dataset/PenandaTahap";
import RingkasanValidasi from "../components/dataset/RingkasanValidasi";
import PanelKualitas from "../components/dataset/PanelKualitas";
import TahapSelesai from "../components/dataset/TahapSelesai";
import TahapValidasiKolom from "../components/dataset/TahapValidasiKolom";
import ProgresImpor from "../components/dataset/ProgresImpor";
import IsiFile from "../components/dataset/IsiFile";
import PratinjauExcel from "../components/dataset/PratinjauExcel";
import { imporBerjalan, perluPerSheet } from "../utils/keputusanImpor";
import { formatAngka, formatPeriode, formatUkuran, formatWaktu } from "../utils/format";

// Error aksi: pesan, kode, rincian, dan data tambahan (mis. dataset terbit lain untuk
// PERIODE_SUDAH_TERBIT). Tanpa respons saat impor panjang = koneksi terputus (EC-05).
const bacaError = (err, t) => {
  const detail = getErrorDetail(err);
  return {
    ...detail,
    pesan: err.response ? detail.pesan : t("detail.koneksiTerputus"),
    datasetId: detail.data.dataset_id,
  };
};

// Galat impor latar (v3) dalam bentuk yang sama dengan getErrorDetail()
const galatImpor = (galat) => ({
  pesan: galat?.message ?? "",
  code: galat?.code ?? null,
  rincian: galat?.errors ? Object.values(galat.errors).flat().map(String) : [],
  data: galat ?? {},
});

// Detail dataset (SCR-11). Untuk Admin HR, status draft dan siap tampil sebagai Tahap 2 dan 3
// alur unggah. Dataset lain dan Pimpinan melihat metadata & ringkasan.
export default function DatasetDetail() {
  const { t, i18n } = useTranslation();
  const { id } = useParams();
  const { user } = useOutletContext();
  const location = useLocation();
  const navigate = useNavigate();
  const isAdmin = user.role === "admin_hr"; // tampilan saja; backend tetap mengecek

  const [dataset, setDataset] = useState(null);
  const [loading, setLoading] = useState(true);
  const [gagalMuat, setGagalMuat] = useState("");
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState("");
  const [proses, setProses] = useState(null); // "impor" | "terbitkan" | "batalkan" | "tarik"
  const [konfirmasi, setKonfirmasi] = useState(null); // "terbitkan" | "batalkan" | "kembali" | "tarik"
  const [baruTerbit, setBaruTerbit] = useState(false);
  const [muatUlang, setMuatUlang] = useState(0);
  const [sheetDilihat, setSheetDilihat] = useState(null);

  // Peringatan dari halaman unggah (mis. file identik pernah diunggah)
  const peringatan = location.state?.peringatan ?? [];

  useEffect(() => {
    let aktif = true;
    datasetAPI
      .fetchById(id)
      .then((data) => {
        if (aktif) {
          setDataset(data);
          setGagalMuat("");
        }
      })
      .catch((err) => aktif && setGagalMuat(getErrorMessage(err)))
      .finally(() => aktif && setLoading(false));
    return () => {
      aktif = false;
    };
  }, [id, muatUlang]);

  // v3: impor latar — baca progres berkala sampai selesai atau gagal
  const sedangImpor = imporBerjalan(dataset);
  useEffect(() => {
    if (!sedangImpor) return undefined;
    let aktif = true;
    const jeda = setTimeout(() => {
      datasetAPI.fetchById(id)
        .then((data) => {
          if (!aktif) return;
          setDataset(data);
          if (data.status === "siap") setSuccess(t("detail.berhasil.impor", { jumlah: formatAngka(data.jumlah_baris, i18n.language) }));
        })
        // Gangguan sesaat: coba lagi pada putaran berikutnya
        .catch(() => aktif && setDataset((d) => ({ ...d })));
    }, 2000);
    return () => {
      aktif = false;
      clearTimeout(jeda);
    };
  }, [sedangImpor, dataset, id, t, i18n.language]);

  // Impor 3.000 baris bisa ±1 menit; cegah halaman ditutup di tengah jalan
  useEffect(() => {
    if (proses === null) return undefined;
    const cegah = (e) => {
      e.preventDefault();
      e.returnValue = "";
    };
    window.addEventListener("beforeunload", cegah);
    return () => window.removeEventListener("beforeunload", cegah);
  }, [proses]);

  const jalankan = async (jenis, aksi, pesanSukses) => {
    try {
      setProses(jenis);
      setError(null);
      setSuccess("");
      const hasil = await aksi();
      setDataset(hasil);
      setSuccess(pesanSukses(hasil));
    } catch (err) {
      setError(bacaError(err, t));
    } finally {
      setProses(null);
      setKonfirmasi(null);
    }
  };

  // v3: keputusanLembar hanya untuk file banyak sheet; file besar diimpor di latar (impor.status "antre")
  const impor = (keputusan, keputusanLembar) =>
    jalankan("impor", () => (keputusanLembar === undefined ? datasetAPI.impor(id, keputusan) : datasetAPI.impor(id, keputusan, keputusanLembar)), (hasil) =>
      imporBerjalan(hasil) ? "" : t("detail.berhasil.impor", { jumlah: formatAngka(hasil.jumlah_baris, i18n.language) })
    );
  const terbitkan = () =>
    jalankan("terbitkan", async () => {
      const hasil = await datasetAPI.terbitkan(id);
      setBaruTerbit(true);
      return hasil;
    }, (hasil) => t("detail.berhasil.terbitkan", { jumlah: hasil.distribusi_dibuat }));
  // Draft atau hasil impor dibatalkan, lalu kembali memilih berkas
  const batalkan = async () => {
    try {
      setProses("batalkan");
      setError(null);
      await datasetAPI.batalkan(id);
      navigate("/dataset/unggah", { state: { pesan: t("detail.berhasil.batalkan") } });
    } catch (err) {
      setError(bacaError(err, t));
      setProses(null);
      setKonfirmasi(null);
    }
  };
  const tarik = (alasan) =>
    jalankan("tarik", () => datasetAPI.tarik(id, alasan), (hasil) => t("detail.berhasil.tarik", { jumlah: hasil.distribusi_dicabut }));
  const aksiKonfirmasi = { terbitkan, batalkan, kembali: batalkan, tarik };

  if (loading) return <LoadingSpinner text={t("detail.memuat")} />;

  if (gagalMuat) {
    return (
      <div className="mx-auto w-full max-w-7xl">
        <AlertBox type="error">
          {gagalMuat}{" "}
          <button type="button" className="underline font-semibold" onClick={() => { setLoading(true); setMuatUlang((n) => n + 1); }}>
            {t("detail.cobaLagi")}
          </button>
        </AlertBox>
      </div>
    );
  }

  const bahasa = i18n.language;
  const status = dataset.status;
  const namaKolom = Object.fromEntries(
    dataset.pemetaan
      .filter((p) => ["dikenal", "kolom_baru", "alias"].includes(p.status_pemetaan))
      .map((p) => [p.master_kolom.kode, p.master_kolom.nama])
  );
  const pelaku = [
    ["diunggah", dataset.diunggah_oleh, dataset.created_at],
    ["diimpor", null, dataset.diimpor_pada],
    ["diterbitkan", dataset.diterbitkan_oleh, dataset.diterbitkan_pada],
    ["ditutup", dataset.ditutup_oleh, dataset.ditutup_pada],
  ].filter(([, , waktu]) => waktu);

  // v3: file banyak sheet — pemetaan ditampilkan per sheet yang dipilih
  const banyakSheet = perluPerSheet(dataset);
  const sheetTerpilih = banyakSheet
    ? dataset.lembar.find((s) => s.posisi === sheetDilihat) ?? dataset.lembar.find((s) => s.lembar?.is_utama) ?? dataset.lembar[0]
    : null;

  const tahap = !isAdmin ? null : status === "draft" ? 2 : status === "siap" || (status === "terbit" && baruTerbit) ? 3 : null;

  const pemberitahuan = (
    <>
      {peringatan.filter((p) => p.code === "FILE_PERNAH_DIUNGGAH").map((p) => (
        <AlertBox key={p.dataset_id} type="warning">
          {t("detail.pernahDiunggah", { judul: p.judul })}{" "}
          <Link to={`/dataset/${p.dataset_id}`} className="underline font-semibold">{t("detail.lihatDataset")}</Link>
        </AlertBox>
      ))}

      {/* Di Tahap 2 dan 3, hasil aksi sudah terlihat dari judul dan angkanya */}
      {tahap === null && success && <AlertBox type="success">{success}</AlertBox>}
      {status === "draft" && dataset.impor?.status === "gagal" && !error && (
        <PesanError error={galatImpor(dataset.impor.galat)}><p className="mt-1">{t("progresImpor.gagal")}</p></PesanError>
      )}
      {error && (
        <PesanError error={error}>
          {error.code === "PERIODE_SUDAH_TERBIT" && error.datasetId && (
            <Link to={`/dataset/${error.datasetId}`} className="underline font-semibold">{t("detail.lihatDatasetTerbit")}</Link>
          )}
        </PesanError>
      )}
    </>
  );

  const dialog = (
    <ConfirmDialog
      open={konfirmasi !== null}
      title={t(`detail.konfirmasi.${konfirmasi ?? "terbitkan"}.judul`)}
      message={t(`detail.konfirmasi.${konfirmasi ?? "terbitkan"}.pesan`, {
        judul: dataset.judul, jumlah: dataset.jumlah_penerima_recurring ?? 0,
      })}
      confirmText={t(`detail.aksi.${konfirmasi ?? "terbitkan"}`)}
      danger={konfirmasi !== "terbitkan"}
      requireReason={konfirmasi === "tarik"}
      busy={proses !== null}
      onConfirm={(alasan) => aksiKonfirmasi[konfirmasi](alasan)}
      onCancel={() => setKonfirmasi(null)}
    />
  );

  if (tahap !== null) {
    return (
      <div className="mx-auto w-full max-w-6xl space-y-6">
        <PenandaTahap aktif={tahap} />
        {pemberitahuan}
        {isAdmin && ["draft", "siap"].includes(status) && <PratinjauExcel datasetId={dataset.id} />}
        {tahap === 2 && sedangImpor && <ProgresImpor impor={dataset.impor} />}
        {tahap === 2 && !sedangImpor && (
          <TahapValidasiKolom key={dataset.id} dataset={dataset} sibuk={proses !== null} mengimpor={proses === "impor"}
            onImpor={impor} onKembali={() => setKonfirmasi("kembali")} />
        )}
        {tahap === 3 && (
          <>
          <PanelKualitas dataset={dataset} bolehKonfirmasi={isAdmin} onDiperbarui={setDataset} />
          <TahapSelesai dataset={dataset} sudahTerbit={status === "terbit"} sibuk={proses !== null} namaKolom={namaKolom}
            onTerbitkan={() => setKonfirmasi("terbitkan")} onBatalkan={() => setKonfirmasi("batalkan")} onLihatDetail={() => setBaruTerbit(false)} />
          {banyakSheet && <IsiFile lembar={dataset.lembar} />}
          </>
        )}
        {dialog}
      </div>
    );
  }

  return (
    <div className="mx-auto w-full max-w-7xl space-y-6">
      <div>
        <Link to="/dataset" className="text-sm btn-tautan text-utama">← {t("detail.kembali")}</Link>
        <div className="flex flex-col md:flex-row md:items-start md:justify-between gap-4 mt-2">
          <div className="min-w-0">
            <div className="flex items-center gap-3">
              <h2 className="text-3xl font-bold text-teks">{dataset.judul}</h2>
              <StatusBadge status={status} />
            </div>
            <p className="text-redup mt-1">
              {t("detail.periode", { periode: formatPeriode(dataset.periode, bahasa) })} ·{" "}
              {dataset.nama_file_asli} ({formatUkuran(dataset.ukuran_file, bahasa)})
              {dataset.jumlah_baris != null && ` · ${t("detail.jumlahBaris", { jumlah: formatAngka(dataset.jumlah_baris, bahasa) })}`}
            </p>
            <ul className="text-xs text-redup mt-1 space-y-0.5">
              {pelaku.map(([kunci, orang, waktu]) => (
                <li key={kunci}>{t(`detail.pelaku.${kunci}`, { nama: orang?.name ?? "", waktu: formatWaktu(waktu, bahasa) })}</li>
              ))}
            </ul>
            {dataset.alasan_tutup && <p className="text-sm text-redup mt-1">{t("detail.alasan", { alasan: dataset.alasan_tutup })}</p>}
          </div>

          {isAdmin && (
            <div className="flex shrink-0 items-center gap-3 whitespace-nowrap">
              {status === "terbit" && <Link to="/pemberian-akses" className="btn btn-utama">{t("selesaiUnggah.aturAkses")}</Link>}
              {status === "terbit" && (
                <button type="button" onClick={() => setKonfirmasi("tarik")} disabled={proses !== null}
                  className="btn btn-sekunder !text-bahaya">
                  {t("detail.aksi.tarik")}
                </button>
              )}
            </div>
          )}
        </div>
      </div>

      {pemberitahuan}

      {banyakSheet && <IsiFile lembar={dataset.lembar} sheetAktif={sheetTerpilih.posisi} onPilih={setSheetDilihat} />}

      <PemetaanKolom dataset={banyakSheet ? { pemetaan: sheetTerpilih.pemetaan, kolom_hilang: sheetTerpilih.kolom_hilang } : dataset}
        subjudul={banyakSheet ? sheetTerpilih.nama_sheet : null} />

      {status !== "draft" && <RingkasanValidasi ringkasan={dataset.ringkasan_validasi} namaKolom={namaKolom} />}

      {status !== "draft" && <PanelKualitas dataset={dataset} bolehKonfirmasi={isAdmin} onDiperbarui={setDataset} />}

      {dataset.data_dimusnahkan_pada && (
        <AlertBox type="info">{t("kualitas.dimusnahkan", { waktu: formatWaktu(dataset.data_dimusnahkan_pada, bahasa) })}</AlertBox>
      )}

      {["terbit", "ditarik"].includes(status) && (
        <section className="kartu overflow-hidden" aria-labelledby="judul-distribusi">
          <div className="p-6 pb-2">
            <h3 id="judul-distribusi" className="text-xl font-semibold text-teks">{t("detail.distribusi.judul")}</h3>
            {dataset.distribusi_ringkas && (
              <p className="text-sm text-redup">{t("detail.distribusi.ringkas", dataset.distribusi_ringkas)}</p>
            )}
          </div>
          {/* key: muat ulang setelah tarik agar status distribusi terbaru tampil */}
          <DistribusiTabel key={status} filter={{ dataset_id: dataset.id }} tanpaDataset />
        </section>
      )}

      {dialog}
    </div>
  );
}
