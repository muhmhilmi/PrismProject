// Prisma kaca 3D yang memecah seberkas cahaya menjadi tiga — lambang PRISM: satu data sumber,
// dibagikan ke banyak divisi sesuai haknya. Murni dekoratif (aria-hidden).
export default function Prisma3D({ className = "" }) {
  return (
    <div aria-hidden="true" className={`prisma-panggung ${className}`}>
      <span className="prisma-berkas" />
      <span className="prisma-spektrum" />
      <div className="prisma-sumbu">
        <span className="prisma-muka" />
        <span className="prisma-muka" />
        <span className="prisma-muka" />
        <span className="prisma-tutup" />
        <span className="prisma-tutup bawah" />
      </div>
      <span className="prisma-bayang" />
    </div>
  );
}
