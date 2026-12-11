// Tema tampilan: "terang", "gelap", atau "sistem" (ikuti pengaturan perangkat). Pilihan disimpan
// per browser; tema yang berlaku dipasang sebagai data-theme="light|dark" di <html>.
export const PILIHAN_TEMA = ["terang", "gelap", "sistem"];
const KUNCI = "prism.tema";
const MEDIA = "(prefers-color-scheme: dark)";

export const temaTersimpan = () => {
  try {
    const nilai = window.localStorage.getItem(KUNCI);
    return PILIHAN_TEMA.includes(nilai) ? nilai : "sistem";
  } catch {
    return "sistem";
  }
};

const sistemGelap = () => typeof window.matchMedia === "function" && window.matchMedia(MEDIA).matches;

export const temaBerlaku = (pilihan) => (pilihan === "gelap" || (pilihan === "sistem" && sistemGelap()) ? "dark" : "light");

export function pasangTema(pilihan, { halus = false } = {}) {
  const akar = document.documentElement;
  if (halus) {
    akar.classList.add("ganti-tema");
    window.setTimeout(() => akar.classList.remove("ganti-tema"), 250);
  }
  akar.dataset.theme = temaBerlaku(pilihan);
  const warna = document.querySelector('meta[name="theme-color"]');
  if (warna) warna.setAttribute("content", akar.dataset.theme === "dark" ? "#0b1a21" : "#1e6079");
}

export function simpanTema(pilihan) {
  try {
    window.localStorage.setItem(KUNCI, pilihan);
  } catch {
    // tetap berlaku sampai halaman dimuat ulang
  }
  pasangTema(pilihan, { halus: true });
  window.dispatchEvent(new CustomEvent("prism:tema", { detail: pilihan }));
}

// Ikuti perubahan pengaturan perangkat selama pilihan = "sistem"
export function pantauSistem() {
  if (typeof window.matchMedia !== "function") return () => {};
  const media = window.matchMedia(MEDIA);
  const ubah = () => temaTersimpan() === "sistem" && pasangTema("sistem", { halus: true });
  media.addEventListener?.("change", ubah);
  return () => media.removeEventListener?.("change", ubah);
}
