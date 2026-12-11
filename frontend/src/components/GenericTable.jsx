// gulir (opsional): { label, className } untuk tabel tanpa paginasi. Tabel digulir di dalam kotak
// dengan header menempel; className memberi tinggi maksimal, label dipakai pembaca layar.
export default function GenericTable({ columns, data, renderRow, gulir = null }) {
  const wadah = gulir
    ? { role: "region", "aria-label": gulir.label, tabIndex: 0, className: `relative overflow-auto ${gulir.className}` }
    : { className: "overflow-x-auto" };

  return (
    <div {...wadah}>
      <table className="min-w-full divide-y divide-garis">
        <thead className={`bg-permukaan text-xs text-redup ${gulir ? "sticky top-0 z-10" : ""}`}>
          <tr>
            {columns.map((col, idx) => (
              <th key={idx} scope="col" className="bg-permukaan px-4 py-3 text-left font-semibold whitespace-nowrap">{col}</th>
            ))}
          </tr>
        </thead>
        <tbody className="bg-kartu divide-y divide-garis/70 text-sm text-teks">
          {data.map((item, index) => (
            <tr key={item.id} className="align-top transition-colors hover:bg-utama-muda/40 [&>td:last-child]:whitespace-nowrap">{renderRow(item, index)}</tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
