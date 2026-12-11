import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import { BrowserRouter } from "react-router-dom";
import "./i18n";
import App from "./App";
import { PenyediaToast } from "./components/Toast";
import "./index.css";
import { pantauSistem, pasangTema, temaTersimpan } from "./utils/tema";

// public/tema.js sudah memasang tema sebelum halaman tergambar; ini menyamakan & memantau perangkat
pasangTema(temaTersimpan());
pantauSistem();

createRoot(document.getElementById("root")).render(
  <StrictMode>
    <BrowserRouter>
      <PenyediaToast>
        <App />
      </PenyediaToast>
    </BrowserRouter>
  </StrictMode>
);