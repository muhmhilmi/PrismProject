import { createContext, useContext } from "react";

// Konteks pemberitahuan singkat (lihat components/Toast.jsx). Tanpa provider — mis. di test — tidak melakukan apa-apa.
export const KonteksToast = createContext(() => {});

// const toast = useToast(); toast({ jenis: "sukses" | "galat" | "info", judul, pesan? })
export const useToast = () => useContext(KonteksToast);
