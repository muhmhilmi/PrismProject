import { useId, useState } from "react";
import { useTranslation } from "react-i18next";
import Modal from "./Modal";

const ALASAN_MIN = 10;
const ALASAN_MAKS = 500;

// Konfirmasi sebelum aksi penting (mis. menonaktifkan akun). Pengganti window.confirm
// yang bisa diterjemahkan, diakses keyboard, dan menunjukkan proses yang berjalan.
// requireReason: wajib mengisi alasan 10–500 karakter (cabut akses, tarik dataset);
// onConfirm lalu menerima alasan yang sudah dipangkas.
export default function ConfirmDialog({
  open, title, message, confirmText, danger = false, busy = false, requireReason = false, onConfirm, onCancel,
}) {
  const { t } = useTranslation();
  const idAlasan = useId();
  const [alasan, setAlasan] = useState("");
  const [terbukaSebelumnya, setTerbukaSebelumnya] = useState(open);

  // Setiap kali dialog dibuka, mulai dengan alasan kosong
  if (open !== terbukaSebelumnya) {
    setTerbukaSebelumnya(open);
    if (open) setAlasan("");
  }

  const panjang = alasan.trim().length;
  const alasanSah = !requireReason || (panjang >= ALASAN_MIN && panjang <= ALASAN_MAKS);
  const warnaKonfirmasi = danger ? "btn-bahaya" : "btn-utama";

  return (
    <Modal
      open={open}
      title={title}
      onClose={onCancel}
      busy={busy}
      footer={
        <>
          <button type="button" onClick={onCancel} disabled={busy}
            className="btn btn-sekunder">
            {t("umum.batal")}
          </button>
          <button type="button" onClick={() => onConfirm(requireReason ? alasan.trim() : undefined)} disabled={busy || !alasanSah}
            className={`btn ${warnaKonfirmasi}`}>
            {busy ? t("umum.memproses") : confirmText}
          </button>
        </>
      }
    >
      <p className="text-teks">{message}</p>
      {requireReason && (
        <div className="mt-4">
          <label htmlFor={idAlasan} className="block text-sm text-teks mb-1">{t("konfirmasi.alasan")}</label>
          <textarea id={idAlasan} value={alasan} onChange={(e) => setAlasan(e.target.value)} rows={3}
            maxLength={ALASAN_MAKS} disabled={busy} aria-describedby={`${idAlasan}-info`}
            className="isian" />
          <p id={`${idAlasan}-info`} className="text-xs text-redup mt-1">
            {t("konfirmasi.alasanInfo", { min: ALASAN_MIN, maks: ALASAN_MAKS, jumlah: panjang })}
          </p>
        </div>
      )}
    </Modal>
  );
}
