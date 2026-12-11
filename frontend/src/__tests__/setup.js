import { afterEach } from "vitest";
import { cleanup, configure } from "@testing-library/react";
import "@testing-library/jest-dom/vitest";
// Sama seperti main.jsx: terjemahan siap sebelum komponen apa pun di-render
import "../i18n";

// jsdom belum punya showModal()/close() pada <dialog>; tiru perilaku dasarnya
// lewat atribut "open" agar komponen yang memakai Modal bisa diuji
HTMLDialogElement.prototype.showModal = function () {
  this.setAttribute("open", "");
};
HTMLDialogElement.prototype.close = function () {
  this.removeAttribute("open");
};

// Batas tunggu findBy*/waitFor: bawaan 1 detik terlalu ketat saat seluruh suite berjalan paralel
configure({ asyncUtilTimeout: 3000 });

// Bersihkan komponen yang di-render setelah setiap test
afterEach(() => {
  cleanup();
});
