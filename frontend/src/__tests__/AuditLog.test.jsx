import { readdirSync, readFileSync, statSync } from "node:fs";
import { join } from "node:path";
import { cwd } from "node:process";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { auditLogAPI } from "../services/auditLogAPI";
import AuditLog from "../pages/AuditLog";
import id from "../locales/id.json";
import en from "../locales/en.json";

vi.mock("../services/auditLogAPI", () => ({ auditLogAPI: { fetchAll: vi.fn(), pilihan: vi.fn() } }));

const paginator = (data) => ({ data, current_page: 1, last_page: 1, from: 1, to: data.length, total: data.length });
const log = (atribut = {}) => ({
  id: 1, created_at: "2026-11-05T03:00:00Z", user: { id: 1, name: "Admin Uji", email: "admin@pln.co.id" },
  action: "divisi_diubah", object_type: "Divisi", object_id: "dv-1",
  metadata: { nama: "DIVISI KEUANGAN", sebelum: { nama: "DIVISI KEU" } }, ip_address: "10.0.0.1",
  ...atribut,
});

beforeEach(() => {
  vi.clearAllMocks();
  auditLogAPI.fetchAll.mockResolvedValue(paginator([log()]));
  auditLogAPI.pilihan.mockResolvedValue({
    action: ["divisi_diubah", "login", "logout"],
    object_type: ["Divisi"],
    user: [{ id: 1, name: "Admin Uji", email: "admin@pln.co.id" }],
  });
});

describe("audit log (SCR-17)", () => {
  it("menampilkan baris dengan label aksi & objek, lalu detail metadata JSON", async () => {
    render(<AuditLog />);

    const baris = (await screen.findByText("Divisi diubah", { selector: "td" })).closest("tr");
    expect(within(baris).getByText("Admin Uji")).toBeInTheDocument();
    expect(within(baris).getByText("DIVISI KEUANGAN")).toBeInTheDocument();
    expect(within(baris).getByText("10.0.0.1")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /hapus|ubah|ekspor/i })).not.toBeInTheDocument();

    fireEvent.click(within(baris).getByRole("button"));
    const dialog = within(await screen.findByRole("dialog", { name: "Divisi diubah" }));
    expect(dialog.getByText("divisi_diubah")).toBeInTheDocument();
    expect(dialog.getByText("Divisi · dv-1")).toBeInTheDocument();
    expect(dialog.getByLabelText("Metadata").textContent).toBe(JSON.stringify(log().metadata, null, 2));
  });

  it("aktor sistem dan login gagal ditampilkan tanpa akun", async () => {
    auditLogAPI.fetchAll.mockResolvedValue(paginator([
      log({ id: 2, user: null, action: "distribusi_kedaluwarsa", object_type: "Distribusi", metadata: { aktor: "system", divisi: "DIVISI HUKUM" }, ip_address: null }),
      log({ id: 3, user: null, action: "login_gagal", object_type: null, object_id: null, metadata: { email: "salah@pln.co.id" } }),
    ]));
    render(<AuditLog />);

    const sistem = (await screen.findByText("Distribusi kedaluwarsa")).closest("tr");
    expect(within(sistem).getByText("Sistem")).toBeInTheDocument();
    expect(within(sistem).getByText("DIVISI HUKUM")).toBeInTheDocument();
    const gagal = screen.getByText("Login gagal").closest("tr");
    expect(within(gagal).getByText("salah@pln.co.id")).toBeInTheDocument();
  });

  it("filter tanggal, aksi (multi), pengguna, dan objek dikirim ke API dari halaman 1", async () => {
    render(<AuditLog />);
    await screen.findByText("Divisi diubah", { selector: "td" });

    fireEvent.change(screen.getByLabelText("Dari tanggal"), { target: { value: "2026-11-01" } });
    fireEvent.click(screen.getByText("Semua aksi"));
    fireEvent.click(await screen.findByLabelText(/^Login$/));
    fireEvent.click(screen.getByLabelText(/^Logout$/));
    fireEvent.change(screen.getByLabelText("Pengguna"), { target: { value: "1" } });
    fireEvent.change(screen.getByLabelText("Jenis objek"), { target: { value: "Divisi" } });

    await waitFor(() =>
      expect(auditLogAPI.fetchAll).toHaveBeenLastCalledWith({
        dari: "2026-11-01", sampai: "", action: ["login", "logout"], user_id: "1", object_type: "Divisi", page: 1,
      })
    );
    expect(screen.getByText("2 aksi dipilih")).toBeInTheDocument();
  });

  it("menampilkan teks kosong bila tidak ada aktivitas", async () => {
    auditLogAPI.fetchAll.mockResolvedValue(paginator([]));
    render(<AuditLog />);
    expect(await screen.findByText("Tidak ada aktivitas pada rentang dan filter ini.")).toBeInTheDocument();
  });
});

// Setiap aksi yang dicatat backend punya label di kedua bahasa
const fileBackend = (folder) =>
  readdirSync(folder).flatMap((nama) => {
    const path = join(folder, nama);
    return statSync(path).isDirectory() ? fileBackend(path) : path.endsWith(".php") ? [path] : [];
  });

describe("label aksi audit", () => {
  const aksi = new Set(
    fileBackend(join(cwd(), "../backend/app"))
      .flatMap((file) => readFileSync(file, "utf8").split("\n").filter((baris) => /AuditLog::record(System)?\(/.test(baris)))
      .flatMap((baris) => [...baris.matchAll(/'([a-z_]+)'/g)].map((m) => m[1]).slice(0, 2))
      .filter((nama) => /_|^log(in|out)$/.test(nama))
  );

  it("memindai aksi dari kode backend", () => {
    expect(aksi.size).toBeGreaterThanOrEqual(35);
    expect(aksi).toContain("distribusi_kedaluwarsa");
    expect(aksi).toContain("divisi_dinonaktifkan");
  });

  it.each(["id", "en"])("semua aksi punya label (%s)", (bahasa) => {
    const label = (bahasa === "id" ? id : en).audit.aksi;
    expect([...aksi].filter((a) => !label[a])).toEqual([]);
  });
});
