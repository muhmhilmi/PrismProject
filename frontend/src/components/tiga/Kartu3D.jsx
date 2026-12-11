import { useRef } from "react";

// Kartu yang sedikit miring mengikuti penunjuk (maks. ±5°) dan terangkat saat disorot. Hanya untuk
// penunjuk presisi (mouse/trackpad) dan bila "kurangi gerakan" tidak aktif; di sentuh tetap datar.
const bolehGerak = () =>
  typeof window !== "undefined" && typeof window.matchMedia === "function"
  && window.matchMedia("(pointer: fine)").matches && !window.matchMedia("(prefers-reduced-motion: reduce)").matches;

export default function Kartu3D({ as: Tag = "div", className = "", children, ...props }) {
  const ref = useRef(null);

  const gerak = (e) => {
    const el = ref.current;
    if (!el || !bolehGerak()) return;
    const kotak = el.getBoundingClientRect();
    const x = (e.clientX - kotak.left) / kotak.width - 0.5;
    const y = (e.clientY - kotak.top) / kotak.height - 0.5;
    el.style.setProperty("--ry", `${(x * 10).toFixed(2)}deg`);
    el.style.setProperty("--rx", `${(-y * 10).toFixed(2)}deg`);
    el.style.setProperty("--angkat", "-3px");
  };
  const lepas = () => {
    const el = ref.current;
    if (!el) return;
    el.style.removeProperty("--ry");
    el.style.removeProperty("--rx");
    el.style.removeProperty("--angkat");
  };

  return (
    <Tag ref={ref} onPointerMove={gerak} onPointerLeave={lepas} className={`miring-3d ${className}`} {...props}>
      {children}
    </Tag>
  );
}
