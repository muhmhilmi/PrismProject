import { Link } from "react-router-dom";

// Baris tab berupa tautan: halaman aktif ditentukan URL, jadi bisa dibuka langsung & dibagikan.
// Tampil sebagai kontrol segmen. items: [{ to, label, aktif }]
export default function TabHalaman({ label, items }) {
  return (
    <nav aria-label={label} className="mb-6 inline-flex max-w-full flex-wrap gap-1 rounded-2xl border border-garis bg-kartu p-1 shadow-kartu">
      {items.map((tab) => (
        <Link key={tab.to} to={tab.to} aria-current={tab.aktif ? "page" : undefined}
          className={`rounded-xl px-4 py-2 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-cyan ${
            tab.aktif ? "bg-utama text-di-utama shadow" : "text-utama hover:bg-utama-muda"
          }`}>
          {tab.label}
        </Link>
      ))}
    </nav>
  );
}
