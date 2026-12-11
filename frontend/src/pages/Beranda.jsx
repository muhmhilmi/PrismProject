import { useCallback, useEffect, useState } from "react";
import { Link, useLocation, useOutletContext } from "react-router-dom";
import { useTranslation } from "react-i18next";
import {
  LuArrowRight, LuBookOpen, LuBuilding2, LuChevronRight, LuCloudDownload, LuCloudUpload, LuDownload, LuFileSpreadsheet,
  LuFolderCheck, LuHistory, LuInbox, LuInfo,
} from "react-icons/lu";
import { datasetAPI } from "../services/datasetAPI";
import { kolomAPI } from "../services/kolomAPI";
import { rekapAPI } from "../services/rekapAPI";
import { dataSayaAPI } from "../services/dataSayaAPI";
import { permintaanAPI } from "../services/permintaanAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import AngkaBerjalan from "../components/AngkaBerjalan";
import Istilah from "../components/Istilah";
import LoadingSpinner from "../components/LoadingSpinner";
import MasaBerlaku from "../components/MasaBerlaku";
import PernyataanModal from "../components/PernyataanModal";
import RingkasanRekap from "../components/RingkasanRekap";
import StatusBadge from "../components/StatusBadge";
import GrafikTren from "../components/beranda/GrafikTren";
import Kartu3D from "../components/tiga/Kartu3D";
import Prisma3D from "../components/tiga/Prisma3D";
import PanduanPeran from "../components/beranda/PanduanPeran";
import PerluTindakan from "../components/beranda/PerluTindakan";
import { formatPeriode, formatWaktu, sisaWaktu, waktuRelatif } from "../utils/format";

// Bagian opsional: gagal dimuat tidak menggagalkan beranda
const opsional = (janji) => Promise.resolve().then(janji).catch(() => null);

// Data awal per peran (FR-091). dimuatPada = acuan "x menit lalu" (tidak membaca jam saat render).
const muatData = {
  admin_hr: async () => {
    const [dataset, kolom, beranda, ringkasan] = await Promise.all([
      datasetAPI.fetchAll({ per_page: 1 }), kolomAPI.fetchAll(), rekapAPI.beranda(), opsional(() => rekapAPI.ringkasan()),
    ]);
    return {
      ringkasan,
      dataset: dataset.data[0] ?? null,
      perluDitinjau: kolom.filter((k) => !k.klasifikasi_ditinjau).length,
      ...beranda,
      dimuatPada: Date.now(),
    };
  },
  pimpinan: async () => ({ ringkasan: await rekapAPI.ringkasan() }),
  pic_divisi: async () => {
    const [distribusi, permintaan] = await Promise.all([
      dataSayaAPI.fetchAll(), opsional(() => permintaanAPI.fetchAll({ status: "menunggu" })),
    ]);
    return { distribusi, permintaanMenunggu: permintaan?.data?.length ?? 0 };
  },
};

// Hal yang menunggu tindakan Admin HR / Pimpinan (FR-120, FR-161)
const daftarTindakan = ({ ringkasan, perluDitinjau = 0, dataset }, peran) => [
  ringkasan?.permintaan_menunggu > 0 && { kunci: "permintaan", jumlah: ringkasan.permintaan_menunggu, ke: "/permintaan" },
  ringkasan?.anomali_30_hari > 0 && { kunci: "anomali", jumlah: ringkasan.anomali_30_hari, ke: "/anomali" },
  peran === "admin_hr" && dataset?.status === "siap" && { kunci: "terbit", judul: dataset.judul, ke: `/dataset/${dataset.id}` },
  peran === "admin_hr" && perluDitinjau > 0 && { kunci: "kolom", jumlah: perluDitinjau, ke: "/kolom?perlu_ditinjau=1" },
].filter(Boolean);

// Dashboard per peran (SCR-03, FR-091; desain tim 2026-11, disempurnakan 2026-12 agar terpandu untuk pengguna awam)
export default function Beranda() {
  const { user } = useOutletContext();
  const { t } = useTranslation();
  // Pesan dari halaman sebelumnya, mis. setelah berhasil ganti password
  const { state } = useLocation();

  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [muatUlang, setMuatUlang] = useState(0);

  useEffect(() => {
    let aktif = true;
    muatData[user.role]?.()
      .then((hasil) => aktif && setData(hasil))
      .catch((err) => aktif && setError(getErrorMessage(err)));
    return () => {
      aktif = false;
    };
  }, [user.role, muatUlang]);

  const segarkan = useCallback(() => setMuatUlang((n) => n + 1), []);

  return (
    <div className="mx-auto w-full max-w-[1600px] space-y-6">
      {state?.pesan && <AlertBox type="success">{state.pesan}</AlertBox>}
      {/* Panel pembuka: sapaan + prisma 3D (lambang satu data → banyak divisi) */}
      <section className="panel-pembuka grid items-center gap-2 px-6 py-7 sm:px-8 md:grid-cols-[minmax(0,1fr)_minmax(16rem,22rem)] md:py-6">
        <div className="relative">
          <p className="text-sm font-semibold text-aksen">{t(`peran.${user.role}`)}</p>
          <h2 className="mt-1 text-2xl font-extrabold text-white sm:text-3xl">
            {t("beranda.selamatDatang", { nama: user.name })} <span aria-hidden="true">👋</span>
          </h2>
          <p className="mt-2 max-w-xl text-white/80">{t(`beranda.subjudul.${user.role}`)}</p>
        </div>
        <Prisma3D className="hidden md:grid" />
      </section>

      {error && <AlertBox type="error">{error}</AlertBox>}
      {!error && !data && <LoadingSpinner bentuk="kartu" text={t("umum.memuat")} />}
      {data && (
        <div className="masuk-bertahap space-y-6">
          {user.role === "admin_hr" && <BerandaAdmin {...data} />}
          {user.role === "pimpinan" && <BerandaPimpinan {...data} />}
          {user.role === "pic_divisi" && <BerandaPic {...data} onSelesai={segarkan} />}
        </div>
      )}
    </div>
  );
}

function KartuAngka({ ikon: Ikon, label, nilai, satuan, keterangan }) {
  return (
    <Kartu3D className="kartu kartu-angkat p-6 hover:shadow-melayang">
      <dt className="flex items-start justify-between gap-4 text-redup">
        {label}
        <span aria-hidden="true" className="ikon-timbul">
          <Ikon />
        </span>
      </dt>
      <dd className="mt-3 text-4xl font-extrabold text-tinta">
        <AngkaBerjalan nilai={nilai} /> <span className="text-lg font-bold text-redup">{satuan}</span>
      </dd>
      <dd className="mt-2 text-sm text-redup">{keterangan}</dd>
    </Kartu3D>
  );
}

function BerandaAdmin({ dataset, perluDitinjau, statistik, aktivitas, dimuatPada, ringkasan }) {
  const { t, i18n } = useTranslation();
  const bahasa = i18n.language;

  return (
    <>
      <PerluTindakan item={daftarTindakan({ ringkasan, perluDitinjau, dataset }, "admin_hr")} />

      <dl className="grid gap-4 sm:grid-cols-3">
        <KartuAngka ikon={LuFolderCheck} label={t("beranda.stat.dataset")} nilai={statistik.dataset_terbit}
          satuan={t("beranda.stat.satuanDataset")} keterangan={t("beranda.stat.datasetKet")} />
        <KartuAngka ikon={LuBuilding2} label={t("beranda.stat.divisi")} nilai={statistik.divisi_berakses}
          satuan={t("beranda.stat.satuanDivisi")}
          keterangan={statistik.contoh_divisi.length > 0 ? t("beranda.stat.divisiKet", { contoh: statistik.contoh_divisi.join(", ") }) : t("beranda.stat.divisiKosong")} />
        <KartuAngka ikon={LuCloudDownload} label={t("beranda.stat.unduhan")} nilai={statistik.unduhan_7_hari}
          satuan={t("beranda.stat.satuanUnduhan")} keterangan={t("beranda.stat.unduhanKet")} />
      </dl>

      <div className="grid gap-6 lg:grid-cols-5">
        <div className="lg:col-span-3">
          <GrafikTren tren={ringkasan?.tren_unduhan} />
        </div>
        <section className="kartu flex flex-col p-6 lg:col-span-2" aria-labelledby="beranda-prioritas">
          <div className="flex flex-1 flex-col gap-5">
            <div>
              <h3 id="beranda-prioritas" className="text-xl font-bold">{t("beranda.admin.prioritasJudul")}</h3>
              <p className="mt-2 max-w-2xl text-redup">{t("beranda.admin.prioritasIsi")}</p>
              <p className="mt-3 flex items-center gap-2 text-sm text-redup">
                <LuInfo aria-hidden="true" />
                {t("beranda.admin.formatUnggah")}
              </p>
            </div>
            <div className="mt-auto flex flex-wrap gap-3">
              <Link to="/dataset/unggah" className="btn btn-utama px-6 py-3">
                <LuCloudUpload aria-hidden="true" className="text-lg" />
                {t("beranda.admin.unggah")}
              </Link>
              <Link to="/pemberian-akses/baru" className="btn btn-sekunder px-6 py-3">{t("beranda.admin.beriAkses")}</Link>
            </div>
          </div>

          <div className="mt-5 border-t border-garis pt-4 text-sm text-redup">
            {dataset ? (
              <p className="flex flex-wrap items-center gap-2">
                <span>{t("beranda.admin.datasetTerakhir")}:</span>
                <span className="font-semibold text-tinta">{dataset.judul}</span>
                <span>· {formatPeriode(dataset.periode, bahasa)}</span>
                <StatusBadge status={dataset.status} />
                <Link to={`/dataset/${dataset.id}`} className="font-semibold btn-tautan text-utama">{t("beranda.admin.lihatDataset")}</Link>
              </p>
            ) : (
              <p>{t("beranda.admin.belumAdaDataset")}</p>
            )}
            {perluDitinjau === 0 && <p className="mt-2">{t("beranda.admin.semuaDitinjau")}</p>}
          </div>
        </section>
      </div>

      <PanduanPeran peran="admin_hr" />

      <section className="kartu p-6 sm:p-8" aria-labelledby="beranda-aktivitas">
        <h3 id="beranda-aktivitas" className="text-xl font-bold">{t("beranda.aktivitas.judul")}</h3>
        <p className="mt-1 text-redup">{t("beranda.aktivitas.penjelasan")}</p>
        {aktivitas.length === 0 ? (
          <p className="mt-6 text-redup">{t("beranda.aktivitas.kosong")}</p>
        ) : (
          <ul className="mt-6 space-y-3">
            {aktivitas.map((a) => <BarisAktivitas key={a.id} aktivitas={a} sekarang={dimuatPada} />)}
          </ul>
        )}
        <Link to="/audit-log" className="mt-6 inline-flex items-center gap-1 font-semibold btn-tautan text-utama">
          {t("beranda.aktivitas.semua")}
          <LuArrowRight aria-hidden="true" />
        </Link>
      </section>
    </>
  );
}

// Warna lencana status per aksi
const WARNA_AKSI = {
  data_diunduh: "bg-sukses-muda text-sukses",
  dataset_diunggah: "bg-cyan/10 text-utama",
  dataset_diterbitkan: "bg-sukses-muda text-sukses",
  dataset_dibatalkan: "bg-netral-muda text-redup",
  dataset_ditarik: "bg-bahaya-muda text-bahaya",
  akses_diberikan: "bg-utama-muda text-utama",
  akses_dicabut: "bg-bahaya-muda text-bahaya",
  pernyataan_template_dibuat: "bg-peringatan-muda text-peringatan",
  permintaan_diajukan: "bg-info-muda text-info",
  permintaan_disetujui: "bg-sukses-muda text-sukses",
  permintaan_ditolak: "bg-bahaya-muda text-bahaya",
};

const inisial = (nama) => nama.split(/\s+/).filter(Boolean).slice(0, 2).map((k) => k[0].toUpperCase()).join("");

const tautanAktivitas = ({ objek, pelaku }) => {
  switch (objek.jenis) {
    case "unduhan":
      return `/riwayat-unduhan?user_id=${pelaku?.id ?? ""}&dataset_id=${objek.dataset_id ?? ""}`;
    case "dataset":
      return `/dataset/${objek.id}`;
    case "akses":
      return "/pemberian-akses";
    case "pernyataan":
      return "/pernyataan";
    case "permintaan":
      return `/permintaan/${objek.id}`;
    default:
      return "/audit-log";
  }
};

function BarisAktivitas({ aktivitas, sekarang }) {
  const { t, i18n } = useTranslation();
  const { pelaku, objek, action } = aktivitas;
  const nama = pelaku?.nama ?? t("audit.sistem");
  const asal = pelaku ? (pelaku.divisi ?? t(`peran.${pelaku.peran}`)) : null;
  const label = objek.jenis === "pernyataan" && objek.label ? t("beranda.aktivitas.versi", { versi: objek.label }) : objek.label;

  return (
    <li className="flex items-center gap-4 rounded-xl bg-latar/70 px-5 py-4">
      <span aria-hidden="true" className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-utama-muda font-semibold text-utama">
        {inisial(nama)}
      </span>
      <div className="min-w-0 flex-1">
        <p className="text-tinta">
          <span className="font-semibold">{nama}</span>
          {asal && <span className="text-redup"> ({asal})</span>}{" "}
          {t(`beranda.aktivitas.aksi.${action}`)}
          {label && <span className="font-semibold text-utama"> {label}</span>}
        </p>
        <p className="mt-1 flex flex-wrap items-center gap-2 text-sm text-redup">
          <time dateTime={aktivitas.created_at} title={formatWaktu(aktivitas.created_at, i18n.language)}>
            {waktuRelatif(aktivitas.created_at, i18n.language, sekarang)}
          </time>
          <span aria-hidden="true">•</span>
          <span className={`lencana ${WARNA_AKSI[action] ?? "bg-netral-muda text-netral"}`}>
            {t(`audit.aksi.${action}`)}
          </span>
        </p>
      </div>
      <Link to={tautanAktivitas(aktivitas)} className="inline-flex shrink-0 items-center gap-1 text-sm font-semibold btn-tautan text-utama">
        {t("beranda.aktivitas.rincian")}
        <span className="sr-only">: {t(`audit.aksi.${action}`)} — {nama}</span>
        <LuChevronRight aria-hidden="true" />
      </Link>
    </li>
  );
}

function BerandaPimpinan({ ringkasan }) {
  const { t } = useTranslation();

  return (
    <>
      <PerluTindakan peran="pimpinan" item={daftarTindakan({ ringkasan }, "pimpinan")} />
      {!ringkasan.dataset_terbaru && <p className="text-redup">{t("rekap.kosong")}</p>}
      <RingkasanRekap ringkasan={ringkasan} />
      <div className="grid gap-6 lg:grid-cols-5">
        <div className="lg:col-span-3"><GrafikTren tren={ringkasan.tren_unduhan} /></div>
        <div className="kartu flex flex-col gap-3 p-6 lg:col-span-2">
          <h3 className="font-bold text-tinta">{t("beranda.pimpinan.laporanJudul")}</h3>
          <p className="text-sm text-redup">{t("beranda.pimpinan.laporanIsi")}</p>
          <span className="flex-1" />
          <Link to="/rekap" className="btn btn-utama">{t("beranda.pimpinan.bukaRekap")}</Link>
          <Link to="/riwayat-unduhan" className="btn btn-sekunder">{t("beranda.pimpinan.riwayat")}</Link>
        </div>
      </div>
      <PanduanPeran peran="pimpinan" />
    </>
  );
}

// Batas pengingat "segera berakhir" (SCR-03)
const JAM_PERINGATAN = 48;

const PINTASAN_PIC = [
  { kunci: "katalog", ke: "/katalog", ikon: LuBookOpen },
  { kunci: "permintaan", ke: "/permintaan-saya", ikon: LuInbox },
  { kunci: "riwayat", ke: "/riwayat-unduhan", ikon: LuHistory },
];

function BerandaPic({ distribusi, permintaanMenunggu, onSelesai }) {
  const { t, i18n } = useTranslation();
  const [unduhId, setUnduhId] = useState(null);
  const bahasa = i18n.language;
  // Yang paling baru dibagikan tampil paling menonjol
  const urut = [...distribusi].sort((a, b) => new Date(b.tersedia_pada) - new Date(a.tersedia_pada));
  const [utama, ...lain] = urut;
  const segeraBerakhir = distribusi.filter((d) => {
    const sisa = sisaWaktu(d.berlaku_sampai);
    return !sisa.habis && sisa.hari * 24 + sisa.jam < JAM_PERINGATAN;
  });

  return (
    <>
      {utama ? (
        <section aria-labelledby="beranda-siap" className="kartu relative overflow-hidden p-6 sm:p-8">
          <span aria-hidden="true" className="absolute inset-y-0 left-0 w-1.5 bg-aksen" />
          <p id="beranda-siap" className="text-sm font-semibold text-utama">{t("beranda.pic.dataTerbaru")}</p>
          <div className="mt-3 flex flex-col gap-6 lg:flex-row lg:items-center">
            <span aria-hidden="true" className="hidden h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-utama-muda text-3xl text-utama sm:flex">
              <LuFileSpreadsheet />
            </span>
            <div className="min-w-0 flex-1">
              <h3 className="text-2xl font-bold text-tinta">{utama.dataset.judul}</h3>
              <p className="mt-1 text-redup">
                {formatPeriode(utama.dataset.periode, bahasa)} · {t("dataSaya.jumlahKolom", { jumlah: utama.jumlah_kolom })}
              </p>
              <p className="mt-1 text-sm text-redup">
                {utama.jumlah_unduhan_divisi > 0 ? t("beranda.pic.diunduhDivisi", { jumlah: utama.jumlah_unduhan_divisi }) : t("beranda.pic.belumDiunduh")}
              </p>
            </div>
            <div className="flex flex-col gap-4 sm:flex-row sm:items-end lg:flex-col lg:items-stretch">
              <MasaBerlaku mulai={utama.tersedia_pada} sampai={utama.berlaku_sampai} />
              <button type="button" onClick={() => setUnduhId(utama.id)} className="btn btn-utama px-6 py-3 text-base">
                <LuDownload aria-hidden="true" className="text-lg" />
                {t("beranda.pic.unduhSekarang")}
              </button>
            </div>
          </div>
          <p className="mt-6 border-t border-garis pt-4 text-sm text-redup">
            {t("beranda.pic.siapDiunduh", { jumlah: distribusi.length })}
            {lain.length > 0 && <> · {t("beranda.pic.lainnya", { jumlah: lain.length })}</>}
            {" · "}
            <Link to="/data-saya" className="btn-tautan text-utama">{t("beranda.pic.bukaDataSaya")}</Link>
          </p>
        </section>
      ) : (
        <section aria-labelledby="beranda-siap" className="kartu p-6 sm:p-8">
          <h3 id="beranda-siap" className="text-xl font-bold text-tinta">{t("beranda.pic.belumAdaJudul")}</h3>
          <p className="mt-2 max-w-2xl text-redup">{t("beranda.pic.belumAdaIsi")}</p>
          <p className="mt-1 sr-only">{t("beranda.pic.belumAda")}</p>
        </section>
      )}

      {segeraBerakhir.length > 0 && (
        <section className="kartu border-peringatan/30 p-6" aria-labelledby="beranda-berakhir">
          <h3 id="beranda-berakhir" className="text-sm font-semibold text-peringatan">{t("beranda.pic.segeraBerakhir")}</h3>
          <ul className="mt-2 space-y-2">
            {segeraBerakhir.map((d) => (
              <li key={d.id} className="text-sm">
                <p className="font-medium text-tinta">{d.dataset.judul}</p>
                <p className="text-xs text-redup">{t("dataSaya.berlakuSampai", { waktu: formatWaktu(d.berlaku_sampai, bahasa) })}</p>
              </li>
            ))}
          </ul>
        </section>
      )}

      {permintaanMenunggu > 0 && (
        <AlertBox type="info">
          {t("beranda.pic.permintaanAktif", { jumlah: permintaanMenunggu })}{" "}
          <Link to="/permintaan-saya" className="font-semibold underline">{t("beranda.pic.lihatPermintaan")}</Link>
        </AlertBox>
      )}

      <section aria-labelledby="judul-pintasan">
        <h3 id="judul-pintasan" className="mb-3 font-bold text-tinta">{t("beranda.pintasan.judul")}</h3>
        <ul className="grid gap-4 sm:grid-cols-3">
          {PINTASAN_PIC.map(({ kunci, ke, ikon: Ikon }) => (
            <li key={kunci}>
              <Kartu3D as={Link} to={ke} className="kartu kartu-angkat group flex h-full items-start gap-4 p-5 hover:shadow-melayang focus-visible:outline-2 focus-visible:outline-cyan">
                <span aria-hidden="true" className="ikon-timbul">
                  <Ikon />
                </span>
                <span className="min-w-0">
                  <span className="flex items-center gap-1 font-semibold text-tinta">
                    {t(`beranda.pintasan.${kunci}.judul`)}
                    <LuChevronRight aria-hidden="true" className="text-redup transition-transform group-hover:translate-x-0.5" />
                  </span>
                  <span className="mt-1 block text-sm text-redup">{t(`beranda.pintasan.${kunci}.isi`)}</span>
                </span>
              </Kartu3D>
            </li>
          ))}
        </ul>
      </section>

      <PanduanPeran peran="pic_divisi" />

      <p className="flex flex-wrap items-center gap-x-2 text-sm text-redup">
        <Istilah kunci="masaBerlaku">{t("istilah.masaBerlaku.judul")}</Istilah>
        <span aria-hidden="true">·</span>
        <Istilah kunci="pernyataan">{t("istilah.pernyataan.judul")}</Istilah>
        <span aria-hidden="true">·</span>
        <Istilah kunci="samarkan">{t("istilah.samarkan.judul")}</Istilah>
      </p>

      {unduhId && (
        <PernyataanModal distribusiId={unduhId} onClose={() => setUnduhId(null)}
          onSelesai={onSelesai} onTidakAktif={() => (setUnduhId(null), onSelesai())} />
      )}
    </>
  );
}
