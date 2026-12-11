import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { useTranslation } from "react-i18next";
import { LuPencil, LuPlus, LuSheet, LuX } from "react-icons/lu";
import { lembarAPI } from "../services/lembarAPI";
import { kolomAPI } from "../services/kolomAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import ConfirmDialog from "../components/ConfirmDialog";
import HeaderHalaman from "../components/HeaderHalaman";
import LoadingSpinner from "../components/LoadingSpinner";
import StatusBadge from "../components/StatusBadge";
import { useToast } from "../utils/toast";

const normal = (teks) => teks.replace(/\s+/g, " ").trim().toLowerCase();

// Kelola jenis data (v3): setiap sheet di file bulanan adalah satu jenis data. Admin HR bisa
// mengganti nama, menambah nama sheet lain yang dikenali, memilih kolom NIP, dan menonaktifkan.
export default function JenisData() {
  const { t } = useTranslation();
  const toast = useToast();
  const [lembar, setLembar] = useState([]);
  const [kolom, setKolom] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const [ubahNama, setUbahNama] = useState(null); // { id, nama }
  const [aliasBaru, setAliasBaru] = useState({});
  const [statusTarget, setStatusTarget] = useState(null);
  const [muatUlang, setMuatUlang] = useState(0);

  useEffect(() => {
    let aktif = true;
    Promise.all([lembarAPI.fetchAll(), kolomAPI.fetchAll()])
      .then(([l, k]) => {
        if (!aktif) return;
        setLembar(l);
        setKolom(k);
        setError("");
      })
      .catch((err) => aktif && setError(getErrorMessage(err)))
      .finally(() => aktif && setLoading(false));
    return () => {
      aktif = false;
    };
  }, [muatUlang]);

  const jalankan = async (aksi, pesan) => {
    try {
      setBusy(true);
      setError("");
      await aksi();
      if (pesan) toast({ jenis: "sukses", judul: pesan });
      setMuatUlang((n) => n + 1);
      return true;
    } catch (err) {
      setError(getErrorMessage(err));
      return false;
    } finally {
      setBusy(false);
    }
  };

  const simpanNama = async (e) => {
    e.preventDefault();
    if (await jalankan(() => lembarAPI.update(ubahNama.id, { nama: ubahNama.nama.trim() }), t("jenisData.berhasil.nama"))) setUbahNama(null);
  };

  const tambahAlias = async (e, l) => {
    e.preventDefault();
    const nama = (aliasBaru[l.id] ?? "").trim();
    if (nama && await jalankan(() => lembarAPI.addAlias(l.id, nama), t("jenisData.berhasil.alias", { nama }))) {
      setAliasBaru((a) => ({ ...a, [l.id]: "" }));
    }
  };

  const ubahStatus = async () => {
    const target = statusTarget;
    await jalankan(() => lembarAPI.setStatus(target.id, !target.is_active),
      t(target.is_active ? "jenisData.berhasil.nonaktif" : "jenisData.berhasil.aktif", { nama: target.nama }));
    setStatusTarget(null);
  };

  return (
    <div className="mx-auto w-full max-w-5xl space-y-6">
      <Link to="/dataset" className="text-sm btn-tautan text-utama">← {t("kolom.kembali")}</Link>
      <HeaderHalaman judul={t("jenisData.judul")} penjelasan={t("jenisData.penjelasan")} istilah="jenisData" />

      {error && <AlertBox type="error">{error}</AlertBox>}
      {loading && <LoadingSpinner text={t("jenisData.memuat")} />}

      {!loading && (
        <ul className="space-y-4">
          {lembar.map((l) => {
            const kolomLembar = kolom.filter((k) => k.lembar_id === l.id && k.is_active);
            const sedangUbah = ubahNama?.id === l.id;
            return (
              <li key={l.id} className="kartu p-5 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                  <div className="flex min-w-0 items-start gap-3">
                    <span aria-hidden="true" className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-utama-muda text-xl text-utama"><LuSheet /></span>
                    <div className="min-w-0">
                      {sedangUbah ? (
                        <form onSubmit={simpanNama} className="flex flex-wrap items-center gap-2">
                          <label htmlFor={`nama-${l.id}`} className="sr-only">{t("jenisData.nama")}</label>
                          <input id={`nama-${l.id}`} value={ubahNama.nama} maxLength={150} autoFocus required
                            onChange={(e) => setUbahNama({ ...ubahNama, nama: e.target.value })} className="isian text-sm" />
                          <button type="submit" disabled={busy || !ubahNama.nama.trim()} className="btn btn-utama btn-kecil">{t("umum.simpan")}</button>
                          <button type="button" onClick={() => setUbahNama(null)} className="btn btn-sekunder btn-kecil">{t("umum.batal")}</button>
                        </form>
                      ) : (
                        <h3 className="flex flex-wrap items-center gap-2 text-lg font-semibold text-tinta">
                          {l.nama}
                          <button type="button" onClick={() => setUbahNama({ id: l.id, nama: l.nama })} aria-label={t("jenisData.gantiNama", { nama: l.nama })}
                            className="rounded-lg p-1 text-redup hover:text-utama"><LuPencil aria-hidden="true" /></button>
                        </h3>
                      )}
                      <p className="mt-0.5 text-sm text-redup">
                        {l.is_utama ? t("jenisData.pokok") : t("jenisData.jumlahKolom", { jumlah: l.jumlah_kolom })}
                        {l.kolom_perlu_ditinjau > 0 && (
                          <> · <Link to="/kolom?perlu_ditinjau=1" className="btn-tautan text-peringatan">{t("jenisData.perluDitinjau", { jumlah: l.kolom_perlu_ditinjau })}</Link></>
                        )}
                      </p>
                    </div>
                  </div>
                  <div className="flex items-center gap-3">
                    <StatusBadge status={l.is_active ? "aktif" : "nonaktif"} />
                    {!l.is_utama && (
                      <button type="button" onClick={() => setStatusTarget(l)} disabled={busy}
                        className={`btn-tautan text-sm ${l.is_active ? "text-bahaya" : "text-sukses"}`}>
                        {t(l.is_active ? "kolom.aksi.nonaktifkan" : "kolom.aksi.aktifkan")}
                      </button>
                    )}
                  </div>
                </div>

                <div className="mt-5 grid gap-5 md:grid-cols-2">
                  <div>
                    <p className="text-sm font-semibold text-tinta">{t("jenisData.namaSheet")}</p>
                    <p className="text-xs text-redup">{t("jenisData.namaSheetArti")}</p>
                    <ul className="mt-2 flex flex-wrap gap-1.5">
                      {l.alias.map((a) => {
                        const resmi = normal(a.nama) === normal(l.nama);
                        return (
                          <li key={a.id} className="inline-flex items-center gap-1 rounded-full bg-utama-muda py-0.5 pl-3 pr-1 text-sm text-tinta">
                            {a.nama}
                            {!resmi ? (
                              <button type="button" disabled={busy} onClick={() => jalankan(() => lembarAPI.removeAlias(l.id, a.id), t("jenisData.berhasil.hapusAlias", { nama: a.nama }))}
                                aria-label={t("jenisData.hapusAlias", { nama: a.nama })} className="rounded-full p-1 text-redup hover:text-bahaya"><LuX aria-hidden="true" /></button>
                            ) : <span className="pr-2" />}
                          </li>
                        );
                      })}
                    </ul>
                    <form onSubmit={(e) => tambahAlias(e, l)} className="mt-2 flex gap-2">
                      <label htmlFor={`alias-${l.id}`} className="sr-only">{t("jenisData.tambahAlias")}</label>
                      <input id={`alias-${l.id}`} value={aliasBaru[l.id] ?? ""} maxLength={255} placeholder={t("jenisData.tambahAliasContoh")}
                        onChange={(e) => setAliasBaru((a) => ({ ...a, [l.id]: e.target.value }))} className="isian text-sm" />
                      <button type="submit" disabled={busy || !(aliasBaru[l.id] ?? "").trim()} aria-label={t("jenisData.tambah")} className="btn btn-sekunder btn-kecil">
                        <LuPlus aria-hidden="true" />
                      </button>
                    </form>
                  </div>

                  <div>
                    <label htmlFor={`kunci-${l.id}`} className="text-sm font-semibold text-tinta">{t("jenisData.kolomNip")}</label>
                    <p className="text-xs text-redup">{t(l.is_utama ? "jenisData.kolomNipPokok" : "jenisData.kolomNipArti")}</p>
                    <select id={`kunci-${l.id}`} value={l.kolom_kunci?.id ?? ""} disabled={busy || l.is_utama}
                      onChange={(e) => jalankan(() => lembarAPI.setKunci(l.id, e.target.value === "" ? null : Number(e.target.value)), t("jenisData.berhasil.kunci"))}
                      className="isian mt-2 text-sm">
                      <option value="">{t("jenisData.tanpaNip")}</option>
                      {kolomLembar.map((k) => <option key={k.id} value={k.id}>{k.nama}</option>)}
                    </select>
                    {!l.is_utama && !l.kolom_kunci && <p className="mt-1 text-xs text-peringatan">{t("jenisData.tanpaNipAkibat")}</p>}
                  </div>
                </div>
              </li>
            );
          })}
        </ul>
      )}

      <ConfirmDialog
        open={statusTarget !== null}
        title={t(statusTarget?.is_active ? "jenisData.konfirmasi.nonaktif" : "jenisData.konfirmasi.aktif", { nama: statusTarget?.nama })}
        message={t(statusTarget?.is_active ? "jenisData.konfirmasi.pesanNonaktif" : "jenisData.konfirmasi.pesanAktif")}
        confirmText={t(statusTarget?.is_active ? "kolom.aksi.nonaktifkan" : "kolom.aksi.aktifkan")}
        danger={statusTarget?.is_active}
        busy={busy}
        onConfirm={ubahStatus}
        onCancel={() => setStatusTarget(null)}
      />
    </div>
  );
}
