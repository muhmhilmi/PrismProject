import { useEffect, useId, useRef } from "react";
import { useTranslation } from "react-i18next";
import { IoClose } from "react-icons/io5";

// Modal memakai elemen <dialog> bawaan browser: fokus terkunci di dalam modal,
// Esc menutup, dan fokus kembali ke tombol pemicu saat ditutup.
// busy = true mencegah modal ditutup selama proses (mis. menyimpan) berjalan.
export default function Modal({ open, title, onClose, children, footer, busy = false }) {
  const dialogRef = useRef(null);
  const judulId = useId();
  const { t } = useTranslation();

  useEffect(() => {
    const dialog = dialogRef.current;
    if (!open) {
      if (dialog.open) dialog.close();
      return undefined;
    }

    // Browser hanya mengembalikan fokus bila <dialog> ditutup; halaman sering melepas modal
    // dari DOM ({x && <Modal open />}), jadi fokus dikembalikan sendiri saat ditutup/dilepas
    const pemicu = document.activeElement;
    if (!dialog.open) dialog.showModal();
    return () => {
      if (dialog.open) dialog.close();
      if (pemicu instanceof HTMLElement && pemicu.isConnected) pemicu.focus();
    };
  }, [open]);

  // Tombol Esc memicu event "cancel"; tutup lewat onClose agar state induk ikut berubah
  const handleCancel = (e) => {
    e.preventDefault();
    if (!busy) onClose();
  };

  return (
    <dialog
      ref={dialogRef}
      onCancel={handleCancel}
      aria-labelledby={judulId}
      className="m-auto w-[calc(100%-2rem)] max-w-2xl rounded-kartu border border-garis p-0 shadow-melayang backdrop:bg-tinta/45 backdrop:backdrop-blur-[2px] open:animate-dialog"
    >
      {open && (
        <div className="flex max-h-[calc(100dvh-4rem)] flex-col">
          <div className="flex items-start justify-between gap-4 border-b border-garis px-4 py-3 sm:px-6 sm:py-4">
            <h3 id={judulId} className="text-lg font-bold text-tinta">{title}</h3>
            <button type="button" onClick={onClose} disabled={busy} aria-label={t("umum.tutup")}
              className="-mr-2 rounded-lg p-1 text-redup transition-colors hover:bg-utama-muda hover:text-tinta focus-visible:outline-2 focus-visible:outline-cyan disabled:opacity-50">
              <IoClose aria-hidden="true" className="text-2xl" />
            </button>
          </div>
          <div className="overflow-y-auto px-4 py-5 sm:px-6">{children}</div>
          {footer && <div className="flex justify-end gap-2 border-t border-garis bg-permukaan/70 px-4 py-3 sm:px-6 sm:py-4">{footer}</div>}
        </div>
      )}
    </dialog>
  );
}
