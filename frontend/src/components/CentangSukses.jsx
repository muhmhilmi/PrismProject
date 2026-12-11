// Tanda centang yang "tergambar" saat sebuah proses selesai (mis. file selesai diunduh).
export default function CentangSukses({ ukuran = 72 }) {
  return (
    <span aria-hidden="true" className="inline-flex animate-lingkar items-center justify-center rounded-full bg-sukses-muda ring-8 ring-sukses-muda/50"
      style={{ width: ukuran, height: ukuran }}>
      <svg viewBox="0 0 24 24" width={ukuran * 0.5} height={ukuran * 0.5} fill="none" stroke="currentColor" strokeWidth="2.6"
        strokeLinecap="round" strokeLinejoin="round" className="text-sukses">
        <path d="M5 12.5 10 17.5 19 7.5" strokeDasharray="48" className="animate-centang" />
      </svg>
    </span>
  );
}
