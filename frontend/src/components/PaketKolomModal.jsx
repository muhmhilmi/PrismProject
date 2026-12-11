import { useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { pemberianAksesAPI } from "../services/pemberianAksesAPI";
import { getErrorMessage } from "../services/api";
import AlertBox from "./AlertBox";
import KlasifikasiBadge from "./KlasifikasiBadge";
import LoadingSpinner from "./LoadingSpinner";
import Modal from "./Modal";
import { kelompokkanKolom } from "../utils/kategoriKolom";

// Daftar field dalam paket kolom satu akses divisi. Hanya lihat, jadi Pimpinan juga bisa membukanya.
export default function PaketKolomModal({ akses, onClose }) {
  const { t } = useTranslation();
  const [kolom, setKolom] = useState(null);
  const [error, setError] = useState("");

  useEffect(() => {
    let aktif = true;
    pemberianAksesAPI
      .fetchKolom(akses.id)
      .then((data) => aktif && setKolom(data))
      .catch((err) => aktif && setError(getErrorMessage(err)));
    return () => {
      aktif = false;
    };
  }, [akses.id]);

  return (
    <Modal open title={t("pemberian.paket.judul", { divisi: akses.divisi.nama })} onClose={onClose}>
      {error && <AlertBox type="error">{error}</AlertBox>}
      {!error && kolom === null && <LoadingSpinner text={t("pemberian.paket.memuat")} />}
      {kolom !== null && (
        <div className="max-h-96 overflow-y-auto space-y-4">
          {kelompokkanKolom(kolom).map((grup) => (
            <section key={grup.kategori}>
              <h4 className="text-xs font-semibold uppercase tracking-wide text-redup">{t(`kategoriKolom.${grup.kategori}`)}</h4>
              <ul className="divide-y divide-garis">
                {grup.kolom.map((k) => (
                  <li key={k.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                    <span>
                      <span className="text-teks">{k.nama}</span>
                      {!k.is_active && <span className="block text-xs text-peringatan">{t("pemberian.paket.nonaktif")}</span>}
                    </span>
                    <KlasifikasiBadge klasifikasi={k.klasifikasi} />
                  </li>
                ))}
              </ul>
            </section>
          ))}
        </div>
      )}
    </Modal>
  );
}
