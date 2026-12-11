#!/usr/bin/env node
// Peluncur pengembangan PRISM — satu perintah untuk backend + antrean + frontend (Windows, macOS, Linux).
//
//   npm start            siapkan yang belum ada, lalu jalankan ketiga layanan & buka browser
//   npm start -- --no-open      tanpa membuka browser
//   npm run demo         KOSONGKAN database lokal lalu isi data demo fiktif (minta konfirmasi)
//   npm run demo -- --yes       tanpa konfirmasi
//
// Tanpa dependensi npm: hanya modul bawaan Node.js. Tidak pernah dipakai di production
// (production memakai docker-compose, lihat docs/DEPLOYMENT.md).

import { spawn, spawnSync } from "node:child_process";
import crypto from "node:crypto";
import fs from "node:fs";
import net from "node:net";
import path from "node:path";
import readline from "node:readline";
import { fileURLToPath } from "node:url";

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const BACKEND = path.join(ROOT, "backend");
const FRONTEND = path.join(ROOT, "frontend");
const ENV_FILE = path.join(BACKEND, ".env");
const WIN = process.platform === "win32";
const PORT_API = 8000;
const PORT_WEB = 5173;
const URL_WEB = `http://localhost:${PORT_WEB}`;

const args = process.argv.slice(2);
const perintah = args.find((a) => !a.startsWith("-")) ?? "start";
const opsi = new Set(args.filter((a) => a.startsWith("-")));

// ───────────────────────── tampilan ─────────────────────────
const warna = process.stdout.isTTY && !process.env.NO_COLOR;
const w = (kode) => (teks) => (warna ? `\x1b[${kode}m${teks}\x1b[0m` : String(teks));
const tebal = w(1), redup = w(2), merah = w(31), hijau = w(32), kuning = w(33), biru = w(34), ungu = w(35), sian = w(36);
const langkah = (teks) => console.log(`${sian("›")} ${teks}`);
const ok = (teks) => console.log(`${hijau("✓")} ${teks}`);
const peringatan = (teks) => console.log(`${kuning("!")} ${teks}`);
class Gagal extends Error {}
const gagal = (teks) => {
  throw new Gagal(teks);
};

// ───────────────────────── utilitas proses ─────────────────────────
// Program .cmd/.bat (npm, composer) di Windows hanya bisa dijalankan lewat shell
// Dengan shell, perintah dikirim sebagai satu baris (argumen sudah dikutip pemanggil); Node 22+
// memperingatkan (DEP0190) bila argumen dipisah sementara shell aktif.
const satuBaris = (cmd, argumen, shell) => (shell ? [[cmd, ...argumen].join(" "), []] : [cmd, argumen]);

function jalankan(cmd, argumen, { cwd = ROOT, shell = false, diam = false, env } = {}) {
  const hasil = spawnSync(...satuBaris(cmd, argumen, shell), {
    cwd,
    shell,
    env: { ...process.env, ...env },
    stdio: diam ? "pipe" : "inherit",
    encoding: "utf8",
  });
  if (hasil.error && hasil.error.code === "ENOENT") return { status: 127, stdout: "", stderr: "" };
  return { status: hasil.status ?? 1, stdout: hasil.stdout ?? "", stderr: hasil.stderr ?? "" };
}

// Di Windows, `php` bisa berupa php.exe (XAMPP, Laragon, unduhan resmi) atau php.bat (Laravel Herd).
// File .bat hanya bisa dijalankan lewat shell, dan argumennya harus dikutip sendiri.
const kutipCmd = (a) => (/[\s"&|<>^()%!]/.test(a) ? `"${a.replace(/"/g, '""')}"` : a);
let _php;
function php() {
  if (_php) return _php;
  _php = { cmd: "php", shell: false, lokasi: "php" };
  // PRISM_PHP=C:\path\php.exe memaksa PHP tertentu (mis. saat ada beberapa versi)
  if (process.env.PRISM_PHP) return (_php = bentukPhp(process.env.PRISM_PHP));
  if (WIN) {
    const lokasi = spawnSync("where", ["php"], { encoding: "utf8" }).stdout?.split(/\r?\n/).find(Boolean)?.trim();
    if (lokasi) _php = bentukPhp(lokasi);
  }
  return _php;
}
function bentukPhp(lokasi) {
  return /\.(bat|cmd)$/i.test(lokasi) ? { cmd: `"${lokasi}"`, shell: true, lokasi } : { cmd: lokasi, shell: false, lokasi };
}

// PHP tidak ada di PATH terminal ini (sering terjadi bila terminal dibuka sebelum Herd/Laragon dipasang,
// atau dari aplikasi lain). Cari di lokasi pemasangan umum di Windows.
function kandidatPhpWindows() {
  const home = process.env.USERPROFILE ?? "";
  const daftar = [];
  const tambah = (p) => p && fs.existsSync(p) && daftar.push(p);
  const isiFolder = (dir, pola) => {
    try {
      return fs.readdirSync(dir).filter((n) => pola.test(n)).map((n) => path.join(dir, n));
    } catch {
      return [];
    }
  };
  const herd = path.join(home, ".config", "herd", "bin");
  tambah(path.join(herd, "php.bat"));
  isiFolder(herd, /^php\d+$/i).forEach((d) => tambah(path.join(d, "php.exe")));
  for (const akar of ["C:\\laragon", "D:\\laragon"]) isiFolder(path.join(akar, "bin", "php"), /^php-/i).forEach((d) => tambah(path.join(d, "php.exe")));
  tambah("C:\\xampp\\php\\php.exe");
  tambah(path.join(home, "scoop", "shims", "php.exe"));
  isiFolder("C:\\tools", /^php/i).forEach((d) => tambah(path.join(d, "php.exe")));
  tambah("C:\\php\\php.exe");
  isiFolder("C:\\Program Files\\PHP", /./).forEach((d) => tambah(path.join(d, "php.exe")));
  return daftar;
}

// PRISM tidak memakai auto_prepend_file. php.ini sisa Laravel Herd yang sudah dihapus sering masih
// menunjuk dump-loader.php yang tidak ada, sehingga setiap skrip PHP gagal; dikosongkan agar tetap jalan.
const argPhp = (argumen) => {
  const lengkap = ["-d", "auto_prepend_file=", ...argumen];
  return php().shell ? lengkap.map(kutipCmd) : lengkap;
};
const jalankanPhp = (argumen, opsiJalan = {}) => jalankan(php().cmd, argPhp(argumen), { ...opsiJalan, shell: php().shell });
const artisan = (argumen, opsiJalan = {}) => jalankanPhp(["artisan", ...argumen], { cwd: BACKEND, ...opsiJalan });

function hentikanPohon(anak) {
  if (!anak || anak.exitCode !== null || anak.pid === undefined) return;
  try {
    if (WIN) spawnSync("taskkill", ["/pid", String(anak.pid), "/T", "/F"], { stdio: "ignore" });
    else process.kill(-anak.pid, "SIGTERM");
  } catch {
    try {
      anak.kill();
    } catch {
      /* sudah berhenti */
    }
  }
}

function portTerpakai(port) {
  const coba = (host) =>
    new Promise((selesai) => {
      const soket = net.connect({ port, host });
      soket.setTimeout(700);
      soket.once("connect", () => (soket.destroy(), selesai(true)));
      soket.once("timeout", () => (soket.destroy(), selesai(false)));
      soket.once("error", () => selesai(false));
    });
  return Promise.all([coba("127.0.0.1"), coba("::1")]).then((h) => h.some(Boolean));
}

async function http200(url) {
  try {
    const r = await fetch(url, { signal: AbortSignal.timeout(1500) });
    return r.ok;
  } catch {
    return false;
  }
}

async function tunggu(cek, detik, nama) {
  const batas = Date.now() + detik * 1000;
  while (Date.now() < batas) {
    if (await cek()) return true;
    await new Promise((r) => setTimeout(r, 500));
  }
  peringatan(`${nama} belum merespons setelah ${detik} detik — lihat log di atas.`);
  return false;
}

function bukaBrowser(url) {
  const [cmd, argumen] = WIN ? ["cmd", ["/c", "start", "", url]] : process.platform === "darwin" ? ["open", [url]] : ["xdg-open", [url]];
  try {
    spawn(cmd, argumen, { stdio: "ignore", detached: !WIN }).unref();
  } catch {
    /* tidak ada browser — abaikan */
  }
}

// ───────────────────────── backend/.env ─────────────────────────
function bacaEnv() {
  const isi = {};
  for (const baris of fs.readFileSync(ENV_FILE, "utf8").split(/\r?\n/)) {
    const m = baris.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*)\s*$/);
    if (m) isi[m[1]] = m[2].replace(/^(['"])(.*)\1$/, "$2");
  }
  return isi;
}

// ───────────────────────── persiapan ─────────────────────────
function periksaPhp() {
  const minimum = (JSON.parse(fs.readFileSync(path.join(BACKEND, "composer.json"), "utf8")).require?.php ?? "").replace(/[^0-9.]/g, "");
  const banding = (a, b) => {
    const x = a.split(".").map(Number), y = b.split(".").map(Number);
    for (let i = 0; i < 3; i++) if ((x[i] ?? 0) !== (y[i] ?? 0)) return (x[i] ?? 0) - (y[i] ?? 0);
    return 0;
  };
  const versi = () => {
    const v = jalankanPhp(["-r", "echo PHP_VERSION;"], { diam: true });
    return v.status === 0 ? { versi: v.stdout.trim().split(/\s+/).pop() } : { galat: (v.stderr || v.stdout).trim(), adaTapiGagal: v.status !== 127 };
  };

  let hasil = versi();
  // Tidak ada di PATH, atau versinya terlalu lama: coba lokasi pemasangan umum
  if (WIN && !process.env.PRISM_PHP && (hasil.galat !== undefined || (minimum && banding(hasil.versi, minimum) < 0))) {
    for (const lokasi of kandidatPhpWindows()) {
      const simpan = _php;
      _php = bentukPhp(lokasi);
      const coba = versi();
      if (coba.versi && (!minimum || banding(coba.versi, minimum) >= 0)) {
        hasil = coba;
        peringatan(`PHP tidak ada di PATH terminal ini; memakai ${lokasi}`);
        break;
      }
      _php = simpan;
    }
  }

  if (hasil.galat !== undefined) {
    if (hasil.adaTapiGagal) {
      gagal(`PHP ditemukan (${php().lokasi}) tetapi gagal dijalankan:\n  ${hasil.galat || "(tanpa pesan)"}\n  Periksa php.ini-nya, lalu coba \`php -v\` di terminal ini.`);
    }
    gagal(
      "PHP tidak ditemukan di terminal ini.\n" +
        "  • Cek dengan `php -v`. Bila tidak dikenal: tutup lalu buka lagi terminal/VS Code setelah memasang Laravel Herd (atau PHP lain),\n" +
        "    karena PATH baru hanya terbaca oleh terminal yang dibuka sesudahnya.\n" +
        "  • Atau tunjuk langsung: PowerShell  $env:PRISM_PHP=\"C:\\path\\ke\\php.exe\"; npm start",
    );
  }
  if (minimum && banding(hasil.versi, minimum) < 0) {
    gagal(`PHP ${hasil.versi} (${php().lokasi}) terlalu lama; proyek ini butuh PHP ${minimum} atau lebih baru.\n  Di Herd: pilih PHP 8.5 di menu PHP, lalu buka terminal baru.`);
  }
  ok(`PHP ${hasil.versi}${php().lokasi !== "php" ? `  ${redup(`(${php().lokasi})`)}` : ""}`);
}

// Composer dari PATH; bila tidak ada, yang terpasang di sebelah PHP (Herd), atau composer.phar yang
// diunduh sekali ke .alat/ (diverifikasi SHA-256 dari getcomposer.org). composer.phar dijalankan dengan
// PHP yang sudah ditemukan, jadi tetap jalan walau Composer tidak dipasang.
const COMPOSER_LOKAL = path.join(ROOT, ".alat", "composer.phar");

function cariComposer() {
  if (jalankan("composer", ["--version"], { shell: WIN, diam: true }).status === 0) return { jenis: "path" };
  const dir = php().lokasi === "php" ? null : path.dirname(php().lokasi);
  const folder = dir ? [dir, path.dirname(dir)] : [];
  const phar = [...folder.map((d) => path.join(d, "composer.phar")), COMPOSER_LOKAL].find((f) => fs.existsSync(f));
  if (phar) return { jenis: "phar", lokasi: phar };
  const bat = folder.flatMap((d) => ["composer.bat", "composer.cmd"].map((n) => path.join(d, n))).find((f) => fs.existsSync(f));
  return bat ? { jenis: "bat", lokasi: bat } : null;
}

async function unduhComposer() {
  langkah("Composer belum terpasang — mengunduh composer.phar resmi (sekali saja)…");
  const dasar = "https://getcomposer.org/download/latest-stable/composer.phar";
  try {
    const [isi, sidik] = await Promise.all([
      fetch(dasar, { signal: AbortSignal.timeout(120000) }).then((r) => (r.ok ? r.arrayBuffer() : Promise.reject(new Error(`HTTP ${r.status}`)))),
      fetch(`${dasar}.sha256sum`, { signal: AbortSignal.timeout(30000) }).then((r) => (r.ok ? r.text() : Promise.reject(new Error(`HTTP ${r.status}`)))),
    ]);
    const buffer = Buffer.from(isi);
    const harapan = sidik.trim().split(/\s+/)[0].toLowerCase();
    if (crypto.createHash("sha256").update(buffer).digest("hex") !== harapan) throw new Error("checksum tidak cocok");
    fs.mkdirSync(path.dirname(COMPOSER_LOKAL), { recursive: true });
    fs.writeFileSync(COMPOSER_LOKAL, buffer);
    ok(`composer.phar tersimpan di ${path.relative(ROOT, COMPOSER_LOKAL)}`);
    return { jenis: "phar", lokasi: COMPOSER_LOKAL };
  } catch (e) {
    peringatan(`Gagal mengunduh Composer (${e.message}).`);
    return null;
  }
}

async function jalankanComposer(argumen) {
  const composer = cariComposer() ?? (await unduhComposer());
  if (!composer) return { status: 127, stdout: "", stderr: "" };
  if (composer.jenis === "path") return jalankan("composer", argumen, { cwd: BACKEND, shell: WIN });
  if (composer.jenis === "phar") return jalankanPhp([composer.lokasi, ...argumen], { cwd: BACKEND });
  return jalankan(`"${composer.lokasi}"`, argumen.map(kutipCmd), { cwd: BACKEND, shell: true });
}

async function siapkanBackend() {
  if (!fs.existsSync(ENV_FILE)) {
    fs.copyFileSync(path.join(BACKEND, ".env.example"), ENV_FILE);
    gagal(
      "backend/.env belum ada — sudah saya buatkan dari .env.example.\n" +
        "  Isi dulu DB_USERNAME, DB_PASSWORD, PRISM_ADMIN_EMAIL, PRISM_ADMIN_PASSWORD di backend/.env, lalu jalankan lagi `npm start`.",
    );
  }
  if (!fs.existsSync(path.join(BACKEND, "vendor", "autoload.php"))) {
    langkah("Memasang dependensi PHP (composer install) — hanya sekali…");
    if ((await jalankanComposer(["install", "--no-interaction"])).status !== 0) {
      gagal("composer install gagal. Lihat pesan di atas; bila Composer tidak bisa diunduh, pasang dari https://getcomposer.org lalu coba lagi.");
    }
  }
  if (!bacaEnv().APP_KEY) {
    artisan(["key:generate", "--no-interaction"], { diam: true });
    ok("APP_KEY dibuat");
  }
  artisan(["config:clear"], { diam: true });
}

function siapkanDatabase({ seedBilaKosong }) {
  langkah("Memeriksa database & menjalankan migrasi yang tertunda…");
  const m = artisan(["migrate", "--force", "--no-interaction"], { diam: true });
  if (m.status !== 0) {
    const pesan = (m.stdout + m.stderr).split("\n").find((b) => /SQLSTATE|could not|refused|password|does not exist/i.test(b)) ?? "";
    const env = bacaEnv();
    gagal(
      `Tidak bisa terhubung/migrasi ke PostgreSQL (${env.DB_HOST}:${env.DB_PORT}, database "${env.DB_DATABASE}").\n` +
        `  ${pesan.trim()}\n` +
        "  Pastikan PostgreSQL menyala, database sudah dibuat, dan DB_USERNAME/DB_PASSWORD di backend/.env benar.",
    );
  }
  if (!seedBilaKosong) return;
  const jumlah = artisan(["tinker", "--execute", "echo App\\Models\\User::count();"], { diam: true }).stdout.trim();
  if (jumlah === "0") {
    const env = bacaEnv();
    if (!env.PRISM_ADMIN_EMAIL || !env.PRISM_ADMIN_PASSWORD) {
      gagal("Database masih kosong. Isi PRISM_ADMIN_EMAIL dan PRISM_ADMIN_PASSWORD di backend/.env agar akun Admin HR pertama bisa dibuat.");
    }
    langkah("Database baru — mengisi data awal (89 divisi, 132 kolom, akun Admin HR)…");
    if (artisan(["db:seed", "--force", "--no-interaction"]).status !== 0) gagal("Pengisian data awal gagal (lihat pesan di atas).");
  }
  ok("Database siap");
}

function siapkanFrontend() {
  if (fs.existsSync(path.join(FRONTEND, "node_modules", "vite"))) return;
  langkah("Memasang dependensi frontend (npm install) — hanya sekali…");
  if (jalankan("npm", ["install"], { cwd: FRONTEND, shell: WIN }).status !== 0) gagal("npm install di folder frontend gagal.");
}

// ───────────────────────── layanan yang berjalan ─────────────────────────
const anakAnak = [];
let berhenti = false;

function luncurkan(label, pewarna, cmd, argumen, { cwd, env, saring, shell = false } = {}) {
  const anak = spawn(...satuBaris(cmd, argumen, shell), {
    cwd,
    shell,
    env: { ...process.env, FORCE_COLOR: "1", ...env },
    stdio: ["ignore", "pipe", "pipe"],
    detached: !WIN, // grup proses sendiri agar bisa dihentikan bersama anak-anaknya
  });
  const awalan = pewarna(label.padEnd(4));
  const salur = (aliran) =>
    readline.createInterface({ input: aliran }).on("line", (baris) => {
      if (!saring || !saring(baris)) console.log(`${awalan} ${redup("│")} ${baris}`);
    });
  salur(anak.stdout);
  salur(anak.stderr);
  // Ditunda sejenak: di Windows Ctrl+C sampai ke semua proses sekaligus, jangan dianggap mati mendadak
  anak.on("exit", (kode) =>
    setTimeout(() => {
      if (!berhenti) {
        console.log(merah(`\n${label} berhenti (kode ${kode}). Menghentikan layanan lain…`));
        matikan(1);
      }
    }, 400),
  );
  anak.on("error", (e) => {
    console.log(merah(`${label}: tidak bisa dijalankan (${e.message})`));
    matikan(1);
  });
  anakAnak.push(anak);
  return anak;
}

function matikan(kode = 0) {
  if (berhenti) return;
  berhenti = true;
  anakAnak.forEach(hentikanPohon);
  setTimeout(() => process.exit(kode), 300);
}

// ───────────────────────── perintah ─────────────────────────
async function start() {
  console.log(tebal("\nPRISM — menyiapkan lingkungan pengembangan\n"));
  periksaPhp();
  await siapkanBackend();
  siapkanDatabase({ seedBilaKosong: true });
  siapkanFrontend();

  for (const [port, nama] of [[PORT_API, "backend"], [PORT_WEB, "frontend"]]) {
    if (await portTerpakai(port)) {
      gagal(`Port ${port} (${nama}) sudah dipakai — kemungkinan \`php artisan serve\`/\`npm run dev\` lama masih berjalan di terminal lain. Tutup dulu, lalu jalankan lagi.`);
    }
  }

  console.log(tebal("\nMenjalankan layanan (Ctrl+C untuk berhenti semua)\n"));
  // Server PHP bawaan langsung (bukan `artisan serve`) agar batas unggah bisa dinaikkan tanpa mengubah
  // php.ini: file bulanan v3 berisi puluhan sheet (maks 100 MB)
  const iniDev = ["-d", "upload_max_filesize=110M", "-d", "post_max_size=110M", "-d", "memory_limit=512M", "-d", "max_execution_time=300"];
  const serverPhp = path.join(BACKEND, "vendor", "laravel", "framework", "src", "Illuminate", "Foundation", "resources", "server.php");
  luncurkan("api", biru, php().cmd, argPhp([...iniDev, "-S", `127.0.0.1:${PORT_API}`, serverPhp]), {
    cwd: path.join(BACKEND, "public"),
    shell: php().shell,
    saring: (b) => /(Accepted|Closing)$/.test(b) || /\s\/up\b/.test(b) || /Development Server .* started/.test(b),
  });
  // Antrean: impor file besar (banyak sheet) berjalan di latar dengan progres
  luncurkan("job", ungu, php().cmd, argPhp(["-d", "memory_limit=512M", "artisan", "queue:work", "--tries=1", "--timeout=1800", "--sleep=1", "--memory=512"]), {
    cwd: BACKEND,
    shell: php().shell,
  });
  luncurkan("web", hijau, process.execPath, [path.join(FRONTEND, "node_modules", "vite", "bin", "vite.js"), "--port", String(PORT_WEB), "--strictPort"], {
    cwd: FRONTEND,
  });

  const siap = (await tunggu(() => http200(`http://127.0.0.1:${PORT_API}/up`), 60, "Backend")) && (await tunggu(() => http200(URL_WEB), 60, "Frontend"));
  if (!siap || berhenti) return;

  const env = bacaEnv();
  const adaDemo = artisan(["tinker", "--execute", "echo App\\Models\\Dataset::count();"], { diam: true }).stdout.trim() !== "0";
  console.log(
    [
      "",
      hijau(tebal("  PRISM siap ✓")),
      `  Buka      ${tebal(URL_WEB)}`,
      `  Login     ${env.PRISM_ADMIN_EMAIL || "(PRISM_ADMIN_EMAIL)"}  ${redup("— password: PRISM_ADMIN_PASSWORD di backend/.env")}`,
      ...(adaDemo
        ? [
            `  Unduh     login sebagai PIC: ${tebal("siti.rahmawati@contoh.test")} / ${tebal("DemoPrism2026!")} ${redup("(Admin HR tidak punya tombol unduh)")}`,
            `  Excel     ${redup("file fiktif untuk dicoba diunggah Admin: folder data-demo/")}`,
          ]
        : [`  Data      ${redup("database masih kosong — isi data demo dengan: npm run demo")}`]),
      `  Antrean   ${hijau("aktif")} ${redup("— file Excel besar (banyak sheet) diimpor di latar")}`,
      redup("  Ctrl+C untuk menghentikan semua layanan."),
      "",
    ].join("\n"),
  );
  if (!opsi.has("--no-open")) bukaBrowser(URL_WEB);
}

async function demo() {
  console.log(tebal("\nPRISM — data demo fiktif\n"));
  periksaPhp();
  await siapkanBackend();
  const env = bacaEnv();
  if ((env.APP_ENV ?? "").toLowerCase() === "production") gagal("APP_ENV=production — data demo tidak boleh dibuat di production.");
  if (!env.PRISM_ADMIN_EMAIL || !env.PRISM_ADMIN_PASSWORD) {
    gagal("Isi PRISM_ADMIN_EMAIL dan PRISM_ADMIN_PASSWORD di backend/.env dulu (dipakai untuk membuat ulang akun Admin HR).");
  }

  if (!opsi.has("--yes") && !opsi.has("-y")) {
    const rl = readline.createInterface({ input: process.stdin, output: process.stdout });
    const jawab = await new Promise((r) =>
      rl.question(
        `${kuning("!")} SELURUH isi database "${env.DB_DATABASE}" akan DIHAPUS lalu diganti data demo fiktif.\n  Ketik ${tebal("YA")} untuk lanjut: `,
        r,
      ),
    );
    rl.close();
    if (jawab.trim().toUpperCase() !== "YA") {
      console.log("Dibatalkan — database tidak diubah.");
      return;
    }
  }

  langkah("Mengosongkan database & mengisi data awal…");
  if (artisan(["migrate:fresh", "--seed", "--force", "--no-interaction"]).status !== 0) gagal("migrate:fresh gagal (lihat pesan di atas).");
  langkah("Membuat riwayat pemakaian 1 tahun (±4 menit)…");
  const hasil = artisan(["prism:data-demo", "--no-interaction"]);
  if (hasil.status !== 0) gagal("Pembuatan data demo gagal (lihat pesan di atas).");
  console.log(
    [
      `\n${hijau("✓")} Data demo siap. Jalankan ${tebal("npm start")} lalu buka ${URL_WEB}.`,
      `  • Mengunduh data divisi: login sebagai PIC, mis. ${tebal("siti.rahmawati@contoh.test")} / ${tebal("DemoPrism2026!")} → Dataset Tersedia → Unduh.`,
      `  • File Excel fiktif ada di folder ${tebal("data-demo/")}; "Data Pegawai Desember 2026.xlsx" belum diunggah — coba unggah sebagai Admin HR.`,
    ].join("\n"),
  );
}

// ───────────────────────── main ─────────────────────────
process.on("SIGINT", () => (console.log(redup("\nMenghentikan semua layanan…")), matikan(0)));
process.on("SIGTERM", () => matikan(0));

const daftar = { start, demo };
if (!daftar[perintah]) {
  console.log(`Perintah tidak dikenal: ${perintah}. Pilihan: ${Object.keys(daftar).join(", ")}`);
  process.exit(1);
}
daftar[perintah]().catch((e) => {
  console.error(`\n${merah("✗")} ${e instanceof Gagal ? e.message : e.stack}\n`);
  matikan(1);
});
