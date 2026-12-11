import { LuZap } from "react-icons/lu";

// Logo PRISM: kotak dengan petir. "kuning" untuk sidebar gelap, "teal" untuk latar terang (login).
// Dekoratif — nama aplikasi selalu ditulis sebagai teks di sebelahnya.
export default function LogoPrism({ varian = "kuning", ukuran = "md" }) {
  const kotak = { sm: "h-9 w-9 text-lg", md: "h-11 w-11 text-xl", lg: "h-14 w-14 text-2xl" }[ukuran];
  const warna = varian === "teal"
    ? "bg-gradient-to-br from-[#17a3bf] to-[#0f6b7e] text-aksen shadow-[inset_0_1px_0_rgb(255_255_255/0.35),0_3px_0_#08414e,0_10px_18px_-8px_rgb(8_47_60/0.6)]"
    : "bg-gradient-to-b from-[#f7ee6a] to-aksen text-di-aksen shadow-[inset_0_1px_0_rgb(255_255_255/0.6),0_3px_0_var(--color-tepi-aksen),0_10px_18px_-8px_rgb(0_0_0/0.5)]";

  return (
    <span aria-hidden="true" className={`inline-flex shrink-0 items-center justify-center rounded-xl ${kotak} ${warna}`}>
      <LuZap strokeWidth={2.5} />
    </span>
  );
}
