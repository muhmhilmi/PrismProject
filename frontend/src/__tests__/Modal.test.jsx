import { useState } from "react";
import { describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen } from "@testing-library/react";
import Modal from "../components/Modal";

// showModal()/close() pada <dialog> ditiru di setup.js

const tekanEsc = () => fireEvent(screen.getByRole("dialog"), new Event("cancel", { cancelable: true }));

describe("Modal", () => {
  it("menampilkan judul dan isi saat dibuka", () => {
    render(<Modal open title="Riwayat Nama Divisi" onClose={() => {}}>Isi modal</Modal>);

    expect(screen.getByRole("dialog", { name: "Riwayat Nama Divisi" })).toBeInTheDocument();
    expect(screen.getByText("Isi modal")).toBeInTheDocument();
  });

  it("tidak menampilkan isi saat tertutup", () => {
    render(<Modal open={false} title="Judul" onClose={() => {}}>Isi modal</Modal>);

    expect(screen.queryByText("Isi modal")).not.toBeInTheDocument();
  });

  it("memanggil onClose saat Esc ditekan atau tombol Tutup diklik", () => {
    const onClose = vi.fn();
    render(<Modal open title="Judul" onClose={onClose}>Isi</Modal>);

    tekanEsc();
    fireEvent.click(screen.getByRole("button", { name: "Tutup" }));

    expect(onClose).toHaveBeenCalledTimes(2);
  });

  it("tidak bisa ditutup selama proses berjalan (busy)", () => {
    const onClose = vi.fn();
    render(<Modal open busy title="Judul" onClose={onClose}>Isi</Modal>);

    tekanEsc();

    expect(onClose).not.toHaveBeenCalled();
    expect(screen.getByRole("button", { name: "Tutup" })).toBeDisabled();
  });

  // Bagian 15.6: fokus kembali ke pemicu, termasuk bila modal dilepas dari DOM saat ditutup
  it.each([
    ["ditutup (open=false)", (buka) => <Modal open={buka} title="Detail" onClose={() => {}}>Isi</Modal>],
    ["dilepas dari DOM", (buka) => buka && <Modal open title="Detail" onClose={() => {}}>Isi</Modal>],
  ])("mengembalikan fokus ke tombol pemicu saat %s", (_, modal) => {
    function Halaman() {
      const [buka, setBuka] = useState(false);
      return (
        <>
          <button type="button" onClick={() => setBuka(true)}>Lihat detail</button>
          <button type="button" onClick={() => setBuka(false)}>Selesai</button>
          {modal(buka)}
        </>
      );
    }
    render(<Halaman />);
    const pemicu = screen.getByRole("button", { name: "Lihat detail" });

    pemicu.focus();
    fireEvent.click(pemicu);
    screen.getByRole("button", { name: "Tutup" }).focus();
    fireEvent.click(screen.getByRole("button", { name: "Selesai", hidden: true }));

    expect(screen.queryByText("Isi")).not.toBeInTheDocument();
    expect(pemicu).toHaveFocus();
  });
});
