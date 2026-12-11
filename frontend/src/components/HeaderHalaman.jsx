import Istilah from "./Istilah";

// Header halaman yang sama di semua halaman: judul, satu penjelasan pendek, dan tombol aksi.
// children = tombol di kanan, teksnya tidak pernah membungkus; di layar sempit pindah ke bawah judul.
// istilah (opsional) = kunci penjelasan istilah; tampil sebagai ikon "?" di samping judul.
export default function HeaderHalaman({ judul, penjelasan, istilah, children }) {
  return (
    <div className="mb-6 flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
      <div className="min-w-0">
        <h2 className="flex items-center gap-2 text-2xl font-extrabold tracking-tight text-tinta sm:text-3xl">
          {judul}
          {istilah && <span className="text-base font-normal"><Istilah kunci={istilah} /></span>}
        </h2>
        {penjelasan && <p className="mt-1.5 max-w-2xl text-redup">{penjelasan}</p>}
      </div>
      {children && <div className="flex shrink-0 flex-wrap items-center gap-3 whitespace-nowrap">{children}</div>}
    </div>
  );
}
