import i18n from "i18next";
import { initReactI18next } from "react-i18next";
import id from "./locales/id.json";
import en from "./locales/en.json";

// Bahasa Indonesia default, English opsional (FR-100, BR-080)
export const BAHASA = ["id", "en"];
const BAHASA_DEFAULT = "id";
const KUNCI_PENYIMPANAN = "prism.lang";

// Pilihan bahasa disimpan di browser (A-21). localStorage bisa diblokir
// (mode privat / pengaturan browser), jadi selalu ada nilai cadangan.
export const bacaBahasaTersimpan = () => {
  try {
    const bahasa = localStorage.getItem(KUNCI_PENYIMPANAN);
    return BAHASA.includes(bahasa) ? bahasa : BAHASA_DEFAULT;
  } catch {
    return BAHASA_DEFAULT;
  }
};

export const gantiBahasa = (bahasa) => {
  i18n.changeLanguage(bahasa);
  try {
    localStorage.setItem(KUNCI_PENYIMPANAN, bahasa);
  } catch {
    // Tidak bisa disimpan; bahasa tetap berganti untuk sesi ini
  }
};

// Atribut <html lang> ikut berganti, untuk pembaca layar & ejaan browser
i18n.on("languageChanged", (bahasa) => {
  document.documentElement.lang = bahasa;
});

i18n.use(initReactI18next).init({
  resources: {
    id: { translation: id },
    en: { translation: en },
  },
  lng: bacaBahasaTersimpan(),
  fallbackLng: BAHASA_DEFAULT,
  // Terjemahan sudah ada di bundle, jadi siap dipakai tanpa menunggu
  initAsync: false,
  // React sudah meng-escape teks, tidak perlu escape dua kali
  interpolation: { escapeValue: false },
});

document.documentElement.lang = i18n.language;

export default i18n;
