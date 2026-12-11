import { useTranslation } from "react-i18next";
import Istilah from "./Istilah";

// Kolom yang dikirim tersamar (FR-131)
export default function SamarkanPilihan({ kolom, selected, onChange, disabled }) {
  const { t } = useTranslation();
  if (kolom.length === 0) return null;
  const toggle = (id) => onChange(selected.includes(id) ? selected.filter((x) => x !== id) : [...selected, id]);

  return (
    <fieldset disabled={disabled}>
      <legend className="flex items-center gap-1.5 text-sm font-semibold text-tinta">{t("samarkan.judul")} <Istilah kunci="samarkan" /></legend>
      <p className="text-xs text-redup mb-2">{t("samarkan.penjelasan")}</p>
      <div className="flex flex-wrap gap-x-4 gap-y-1">
        {kolom.map((k) => (
          <label key={k.id} className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={selected.includes(k.id)} onChange={() => toggle(k.id)} aria-label={t("samarkan.label", { nama: k.lembar && !k.lembar.is_utama ? `${k.nama} (${k.lembar.nama})` : k.nama })} />
            {k.nama}
            {/* v3: nama kolom bisa sama di beberapa jenis data */}
            {k.lembar && !k.lembar.is_utama && <span className="text-xs text-redup">({k.lembar.nama})</span>}
          </label>
        ))}
      </div>
    </fieldset>
  );
}
