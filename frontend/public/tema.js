// Dimuat sinkron di <head> sebelum aplikasi: tema dipasang sebelum halaman tergambar, jadi tidak ada
// kedipan terang→gelap. Logika sama dengan src/utils/tema.js (CSP: skrip harus file, bukan inline).
(function () {
  var pilihan = "sistem";
  try {
    pilihan = window.localStorage.getItem("prism.tema") || "sistem";
  } catch (e) {
    // abaikan
  }
  var gelap = pilihan === "gelap" || (pilihan === "sistem" && window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches);
  document.documentElement.setAttribute("data-theme", gelap ? "dark" : "light");
})();
