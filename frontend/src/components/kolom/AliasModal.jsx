import { useState } from "react";
import { useTranslation } from "react-i18next";
import { kolomAPI } from "../../services/kolomAPI";
import { getErrorMessage } from "../../services/api";
import AlertBox from "../AlertBox";
import Modal from "../Modal";

// Perkiraan normalisasi BR-021 untuk tampilan; keputusan akhir tetap di backend
const normal = (teks) => teks.replace(/\s+/g, " ").trim().toLowerCase();

// Daftar nama header lain yang dikenali sebagai kolom ini (FR-021).
// `kolom` diambil dari daftar di halaman, jadi ikut terbarui setelah onChanged().
export default function AliasModal({ kolom, onClose, onChanged }) {
  const { t } = useTranslation();
  const [namaBaru, setNamaBaru] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const jalankan = async (aksi) => {
    try {
      setBusy(true);
      setError("");
      await aksi();
      await onChanged();
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setBusy(false);
    }
  };

  const handleTambah = (e) => {
    e.preventDefault();
    jalankan(async () => {
      await kolomAPI.tambahAlias(kolom.id, namaBaru);
      setNamaBaru("");
    });
  };

  const handleHapus = (alias) => jalankan(() => kolomAPI.hapusAlias(kolom.id, alias.id));

  return (
    <Modal open title={t("kolom.alias.judul", { nama: kolom.nama })} onClose={onClose} busy={busy}>
      <p className="text-sm text-redup mb-4">{t("kolom.alias.penjelasan")}</p>
      {error && <AlertBox type="error">{error}</AlertBox>}

      <ul className="divide-y divide-garis border border-garis rounded-lg mb-4">
        {kolom.alias.map((alias) => {
          const namaResmi = normal(alias.nama) === normal(kolom.nama);
          return (
            <li key={alias.id} className="flex items-center justify-between gap-3 px-4 py-2 text-sm">
              <span>
                {alias.nama}
                <span className="text-xs text-redup"> · {t(`sumberAlias.${alias.sumber}`)}</span>
                {namaResmi && <span className="text-xs text-utama"> · {t("kolom.alias.namaResmi")}</span>}
              </span>
              <button type="button" onClick={() => handleHapus(alias)} disabled={busy || namaResmi}
                title={namaResmi ? t("kolom.alias.tidakBisaHapus") : undefined}
                className="btn-tautan text-bahaya disabled:text-redup disabled:no-underline">
                {t("kolom.alias.hapus")}
              </button>
            </li>
          );
        })}
      </ul>

      <form onSubmit={handleTambah} className="flex gap-2">
        <label htmlFor="alias-baru" className="sr-only">{t("kolom.alias.label")}</label>
        <input id="alias-baru" value={namaBaru} onChange={(e) => setNamaBaru(e.target.value)}
          placeholder={t("kolom.alias.placeholder")} required maxLength={255} disabled={busy}
          className="isian flex-1" />
        <button type="submit" disabled={busy}
          className="btn btn-utama">
          {t("kolom.alias.tambah")}
        </button>
      </form>
    </Modal>
  );
}
