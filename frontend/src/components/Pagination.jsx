import { useTranslation } from "react-i18next";
import { LuChevronLeft, LuChevronRight } from "react-icons/lu";

// Navigasi halaman untuk respons paginator Laravel (current_page, last_page, from, to, total)
export default function Pagination({ meta, onPageChange, disabled = false }) {
  const { t, i18n } = useTranslation();

  if (!meta || meta.total === 0) return null;

  const angka = (n) => new Intl.NumberFormat(i18n.language === "en" ? "en-GB" : "id-ID").format(n);

  return (
    <nav aria-label={t("pagination.label")}
      className="flex items-center justify-between gap-4 border-t border-garis bg-permukaan/60 px-4 py-3 text-sm text-redup">
      <p>{t("pagination.info", { dari: angka(meta.from), sampai: angka(meta.to), total: angka(meta.total) })}</p>
      <div className="flex gap-2">
        <button type="button" className="btn btn-sekunder btn-kecil" disabled={disabled || meta.current_page <= 1}
          onClick={() => onPageChange(meta.current_page - 1)}>
          <LuChevronLeft aria-hidden="true" />
          {t("pagination.sebelumnya")}
        </button>
        <button type="button" className="btn btn-sekunder btn-kecil" disabled={disabled || meta.current_page >= meta.last_page}
          onClick={() => onPageChange(meta.current_page + 1)}>
          {t("pagination.berikutnya")}
          <LuChevronRight aria-hidden="true" />
        </button>
      </div>
    </nav>
  );
}
