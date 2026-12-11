// Pencarian nilai yang tahan salah ketik & singkatan, tanpa ML (v4). Padanan JS dari
// backend/app/Services/Kemiripan.php, dipakai kotak pilihan nilai pada syarat pegawai.

export const normal = (teks) =>
  String(teks ?? "")
    .normalize("NFKD")
    .replace(/\p{Mn}+/gu, "")
    .toLowerCase()
    .replace(/[^0-9a-z]+/g, " ")
    .trim();

const trigramDari = (teks) => {
  const hasil = new Set();
  for (const kata of teks.split(" ")) {
    const k = `  ${kata} `;
    for (let i = 0; i < k.length - 2; i++) hasil.add(k.slice(i, i + 3));
  }
  return hasil;
};

const trigram = (a, b) => {
  const ta = trigramDari(a);
  const tb = trigramDari(b);
  let sama = 0;
  for (const t of ta) if (tb.has(t)) sama++;
  return sama / (ta.size + tb.size - sama);
};

// Sama persis; satu kata dasar ("manajer" ~ "manajemen": awalan sama ≥ 5 huruf & ≥ 80% kata
// terpendek); atau singkatan: huruf pertama sama & huruf-hurufnya urut di kata lain ("tgl" ~ "tanggal")
const kataSama = (a, b) => {
  if (a === b) return true;
  const [pendek, panjang] = a.length <= b.length ? [a, b] : [b, a];
  if (pendek.length < 2 || pendek[0] !== panjang[0]) return false;
  let awalan = 0;
  while (awalan < pendek.length && pendek[awalan] === panjang[awalan]) awalan++;
  if (awalan >= 5 && awalan >= 0.8 * pendek.length) return true;
  let pos = 0;
  for (const huruf of pendek) {
    pos = panjang.indexOf(huruf, pos);
    if (pos === -1) return false;
    pos++;
  }
  return true;
};

const kataBermakna = (teks) => teks.split(" ").filter((k) => k !== "" && !/^\d+$/.test(k));

const kata = (a, b) => {
  const kataA = kataBermakna(a);
  const kataB = kataBermakna(b);
  if (!kataA.length || !kataB.length) return 0;
  const [pendek, panjangAwal] = kataA.length <= kataB.length ? [kataA, kataB] : [kataB, kataA];
  const panjang = [...panjangAwal];
  for (const k of pendek) {
    const i = panjang.findIndex((p) => kataSama(k, p));
    if (i === -1) return 0;
    panjang.splice(i, 1);
  }
  return 0.6 + (0.3 * pendek.length) / Math.max(kataA.length, kataB.length);
};

export const skor = (a, b) => {
  const na = normal(a);
  const nb = normal(b);
  if (!na || !nb) return 0;
  if (na === nb) return 1;
  return Math.max(trigram(na, nb), kata(na, nb));
};

// Skor ketikan terhadap satu nilai: potongan kata di depan/di dalam paling diutamakan,
// lalu kemiripan (salah ketik, singkatan). 0 = tidak cocok.
const AMBANG_CARI = 0.45;
export const skorCari = (ketik, nilai) => {
  const k = normal(ketik);
  const n = normal(nilai);
  if (!k) return 0;
  if (n === k) return 3;
  if (n.startsWith(k)) return 2.5;
  if (n.includes(k)) return 2;
  if (n.split(" ").some((w) => w.startsWith(k))) return 1.9;
  const s = skor(k, n);
  return s >= AMBANG_CARI ? s : 0;
};

/**
 * Nilai yang cocok dengan ketikan, terbaik dulu.
 * nilai: ["MANAJEMEN ATAS", …]; sinonim: [{ frasa: "pejabat", nilai: "MANAJEMEN ATAS" }]
 * → [{ nilai, lewat }] — lewat = frasa kamus sinonim yang membuat nilai itu muncul.
 */
export function cariNilai(ketik, nilai, sinonim = [], batas = 8) {
  const ada = new Set(nilai);
  const terbaik = new Map();
  const catat = (n, s, lewat = null) => {
    if (s > 0 && (!terbaik.has(n) || terbaik.get(n).s < s)) terbaik.set(n, { s, lewat });
  };

  if (!normal(ketik)) {
    return nilai.slice(0, batas).map((n) => ({ nilai: n, lewat: null }));
  }
  for (const n of nilai) catat(n, skorCari(ketik, n));
  // Sinonim hanya dipakai bila nilainya memang ada di data; sedikit di bawah kecocokan langsung
  for (const { frasa, nilai: n } of sinonim) {
    if (ada.has(n)) catat(n, skorCari(ketik, frasa) * 0.95, frasa);
  }

  return [...terbaik.entries()]
    .sort((a, b) => b[1].s - a[1].s || a[0].localeCompare(b[0]))
    .slice(0, batas)
    .map(([n, { lewat }]) => ({ nilai: n, lewat }));
}

// Kolom cocok dengan ketikan pencarian bila nama, kode, atau salah satu aliasnya cocok (0 = tidak)
export const skorKolom = (ketik, kolom) =>
  Math.max(
    skorCari(ketik, kolom.nama),
    kolom.kode ? skorCari(ketik, kolom.kode.replace(/^.*__/, "").replaceAll("_", " ")) : 0,
    ...(kolom.alias ?? []).map((a) => skorCari(ketik, a.nama ?? a)),
    kolom.keterangan ? skorCari(ketik, kolom.keterangan) * 0.9 : 0,
  );
