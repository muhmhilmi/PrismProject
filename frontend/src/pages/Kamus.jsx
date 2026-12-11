import { useEffect, useId, useState } from "react";
import { useTranslation } from "react-i18next";
import { LuTrash2 } from "react-icons/lu";
import { kamusAPI } from "../services/kamusAPI";
import { kolomAPI } from "../services/kolomAPI";
import { getErrorDetail, getErrorMessage } from "../services/api";
import AlertBox from "../components/AlertBox";
import EmptyState from "../components/EmptyState";
import HeaderHalaman from "../components/HeaderHalaman";
import LoadingSpinner from "../components/LoadingSpinner";
import Pagination from "../components/Pagination";
import PesanError from "../components/PesanError";

// Kamus istilah pencocok permintaan (FR-122, v4). Sinonim mengganti kata sebelum dicocokkan
// ("manager" → "manajer"); istilah kolom menunjuk kolom ("tgl lahir" → Birth date); pemetaan nilai
// menunjuk nilai kolom ("pejabat inti" → Jenjang = MANAJEMEN ATAS).
// Entri "koreksi" berasal dari v2 (dibuat otomatis saat Admin menyetujui permintaan); sejak v4 entri baru ditambah manual.
export default function Kamus() {
  const { t } = useTranslation();
  const id = useId();
  const [query, setQuery] = useState({ q: "", page: 1 });
  const [hasil, setHasil] = useState(null);
  const [kolom, setKolom] = useState([]);
  const [kolomSemua, setKolomSemua] = useState([]);
  const [error, setError] = useState("");
  const [galat, setGalat] = useState(null);
  const [form, setForm] = useState({ jenis: "sinonim", frasa: "", ganti: "", master_kolom_id: "", nilai: "" });
  const [nilaiKolom, setNilaiKolom] = useState([]);
  const [muatUlang, setMuatUlang] = useState(0);

  useEffect(() => {
    let aktif = true;
    kamusAPI.fetchAll(query).then((d) => aktif && setHasil(d)).catch((err) => aktif && setError(getErrorMessage(err)));
    return () => {
      aktif = false;
    };
  }, [query, muatUlang]);

  useEffect(() => {
    kolomAPI.fetchAll().then((d) => {
      setKolomSemua(d.filter((k) => k.is_active));
      setKolom(d.filter((k) => k.is_active && k.dapat_difilter && (!k.lembar || k.lembar.is_utama)));
    }).catch(() => {});
  }, []);

  useEffect(() => {
    if (!form.master_kolom_id || form.jenis !== "pemetaan") return;
    kolomAPI.nilai(form.master_kolom_id).then((d) => setNilaiKolom(d.nilai)).catch(() => setNilaiKolom([]));
  }, [form.master_kolom_id, form.jenis]);

  const ubah = (nama, nilai) => setForm((f) => ({ ...f, [nama]: nilai }));

  const simpan = async (e) => {
    e.preventDefault();
    try {
      setGalat(null);
      await kamusAPI.create({
        sinonim: { frasa: form.frasa, ganti: form.ganti },
        kolom: { frasa: form.frasa, master_kolom_id: Number(form.master_kolom_id) },
        pemetaan: { frasa: form.frasa, master_kolom_id: Number(form.master_kolom_id), nilai: form.nilai },
      }[form.jenis]);
      setForm((f) => ({ ...f, frasa: "", ganti: "", nilai: "" }));
      setMuatUlang((n) => n + 1);
    } catch (err) {
      setGalat(getErrorDetail(err));
    }
  };

  const hapus = async (entri) => {
    try {
      await kamusAPI.hapus(entri.id);
      setMuatUlang((n) => n + 1);
    } catch (err) {
      setGalat(getErrorDetail(err));
    }
  };

  const lengkap = form.frasa.trim() && {
    sinonim: form.ganti.trim(), kolom: form.master_kolom_id, pemetaan: form.master_kolom_id && form.nilai.trim(),
  }[form.jenis];
  const pilihanKolom = form.jenis === "kolom" ? kolomSemua : kolom;
  const label = "block text-xs font-semibold text-tinta mb-1";

  return (
    <div className="mx-auto w-full max-w-5xl space-y-4">
      <HeaderHalaman judul={t("kamus.judul")} penjelasan={t("kamus.penjelasan")} />
      {error && <AlertBox type="error">{error}</AlertBox>}
      {galat && <PesanError error={galat} />}

      <form onSubmit={simpan} className="kartu p-4 grid grid-cols-1 md:grid-cols-[auto_1fr_1fr_1fr_auto] gap-3 items-end">
        <div>
          <label htmlFor={`${id}-jenis`} className={label}>{t("kamus.jenis")}</label>
          <select id={`${id}-jenis`} value={form.jenis} onChange={(e) => setForm((f) => ({ ...f, jenis: e.target.value, master_kolom_id: "" }))} className="isian pl-2.5">
            <option value="sinonim">{t("kamus.sinonim")}</option>
            <option value="kolom">{t("kamus.istilahKolom")}</option>
            <option value="pemetaan">{t("kamus.pemetaan")}</option>
          </select>
        </div>
        <div>
          <label htmlFor={`${id}-frasa`} className={label}>{t("kamus.frasa")}</label>
          <input id={`${id}-frasa`} value={form.frasa} onChange={(e) => ubah("frasa", e.target.value)} maxLength={200} placeholder={t("kamus.frasaContoh")} className="isian" />
        </div>
        {form.jenis === "sinonim" ? (
          <div className="md:col-span-2">
            <label htmlFor={`${id}-ganti`} className={label}>{t("kamus.ganti")}</label>
            <input id={`${id}-ganti`} value={form.ganti} onChange={(e) => ubah("ganti", e.target.value)} maxLength={200} placeholder={t("kamus.gantiContoh")} className="isian" />
          </div>
        ) : (
          <>
            <div className={form.jenis === "kolom" ? "md:col-span-2" : ""}>
              <label htmlFor={`${id}-kolom`} className={label}>{t("filter.kolom")}</label>
              <select id={`${id}-kolom`} value={form.master_kolom_id} onChange={(e) => ubah("master_kolom_id", e.target.value)} className="isian pl-2.5">
                <option value="">—</option>
                {pilihanKolom.map((k) => <option key={k.id} value={k.id}>{k.lembar && !k.lembar.is_utama ? `${k.nama} (${k.lembar.nama})` : k.nama}</option>)}
              </select>
            </div>
            {form.jenis === "pemetaan" && (
            <div>
              <label htmlFor={`${id}-nilai`} className={label}>{t("kamus.nilai")}</label>
              <input id={`${id}-nilai`} list={`${id}-daftar`} value={form.nilai} onChange={(e) => ubah("nilai", e.target.value)} maxLength={255} className="isian" />
              <datalist id={`${id}-daftar`}>{nilaiKolom.map((n) => <option key={n} value={n} />)}</datalist>
            </div>
            )}
          </>
        )}
        <button type="submit" disabled={!lengkap} className="btn btn-utama">{t("kamus.tambah")}</button>
      </form>

      <input value={query.q} onChange={(e) => setQuery({ q: e.target.value, page: 1 })} placeholder={t("kamus.cari")} aria-label={t("kamus.cari")} className="isian max-w-xs" />

      {!hasil && !error && <LoadingSpinner text={t("umum.memuat")} />}
      {hasil && (
        <div className="kartu overflow-hidden">
          {hasil.data.length === 0 ? <EmptyState text={t("kamus.kosong")} /> : (
            <table className="w-full text-sm">
              <thead className="bg-permukaan text-left text-xs font-semibold text-redup">
                <tr>
                  <th scope="col" className="px-4 py-2">{t("kamus.frasa")}</th>
                  <th scope="col" className="px-4 py-2">{t("kamus.artinya")}</th>
                  <th scope="col" className="px-4 py-2">{t("kamus.sumber")}</th>
                  <th scope="col" className="px-4 py-2"><span className="sr-only">{t("kamus.aksi")}</span></th>
                </tr>
              </thead>
              <tbody className="divide-y divide-garis">
                {hasil.data.map((k) => (
                  <tr key={k.id}>
                    <td className="px-4 py-2 font-medium">{k.frasa}</td>
                    <td className="px-4 py-2">{k.ganti ? `→ ${k.ganti}` : k.nilai == null ? t("kamus.kolomArti", { kolom: k.kolom?.nama }) : `${k.kolom?.nama} = ${k.nilai}`}</td>
                    <td className="px-4 py-2 text-xs text-redup">{t(`kamus.sumberNilai.${k.sumber}`)}</td>
                    <td className="px-4 py-2 text-right">
                      <button type="button" onClick={() => hapus(k)} className="btn btn-sekunder btn-kecil" aria-label={t("kamus.hapus", { frasa: k.frasa })}>
                        <LuTrash2 aria-hidden="true" />
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
          <Pagination meta={hasil} onPageChange={(page) => setQuery((q) => ({ ...q, page }))} />
        </div>
      )}
    </div>
  );
}
