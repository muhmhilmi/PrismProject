import { useState } from "react";
import { describe, expect, it } from "vitest";
import { fireEvent, render, screen, within } from "@testing-library/react";
import ChecklistPicker from "../components/ChecklistPicker";

const items = [
  { id: 1, label: "NIP", hint: "nip", klasifikasi: "pribadi" },
  { id: 2, label: "Nama Lengkap", hint: "nama_lengkap", klasifikasi: "pribadi" },
  { id: 3, label: "Organisasi 1", hint: "organisasi_1", klasifikasi: "umum" },
  { id: 4, label: "Organisasi 2", hint: "organisasi_2", klasifikasi: "umum" },
  { id: 5, label: "No KTP", hint: "no_ktp", klasifikasi: "sensitif" },
];

const groups = [
  { key: "umum", label: "Umum" },
  { key: "pribadi", label: "Pribadi" },
  { key: "sensitif", label: "Sensitif" },
];

// Komponen terkontrol: induknya yang menyimpan pilihan
function Uji({ awal = [], ...props }) {
  const [selected, setSelected] = useState(awal);
  return (
    <>
      <ChecklistPicker items={items} selected={selected} onChange={setSelected} {...props} />
      <output data-testid="pilihan">{selected.join(",")}</output>
    </>
  );
}

const pilihan = () => screen.getByTestId("pilihan").textContent;
const cari = (teks) => fireEvent.change(screen.getByRole("searchbox"), { target: { value: teks } });

describe("ChecklistPicker", () => {
  it("menghitung yang terpilih dan mengirim pilihan urut sesuai daftar", () => {
    render(<Uji />);
    expect(screen.getByText("0 dari 5 dipilih")).toBeInTheDocument();

    fireEvent.click(screen.getByLabelText("No KTP"));
    fireEvent.click(screen.getByLabelText("NIP"));

    expect(pilihan()).toBe("1,5");
    expect(screen.getByText("2 dari 5 dipilih")).toBeInTheDocument();

    fireEvent.click(screen.getByLabelText("NIP"));
    expect(pilihan()).toBe("5");
  });

  it("mencari di label maupun kode, lalu pilih semua hanya hasil pencarian", () => {
    render(<Uji awal={[5]} />);

    cari("ORGANISASI");
    expect(screen.queryByLabelText("NIP")).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Pilih semua yang tampil (2)" }));
    expect(pilihan()).toBe("3,4,5");

    cari("nama_lengkap");
    expect(screen.getAllByRole("checkbox")).toHaveLength(1);
    fireEvent.click(screen.getByRole("button", { name: "Pilih semua yang tampil (1)" }));
    expect(pilihan()).toBe("2,3,4,5");

    cari("organisasi");
    fireEvent.click(screen.getByRole("button", { name: "Batalkan pilihan yang tampil" }));
    expect(pilihan()).toBe("2,5");

    cari("tidak ada kolom begini");
    expect(screen.getByText("Tidak ada yang cocok.")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Pilih semua yang tampil (0)" })).toBeDisabled();
  });

  it("mengelompokkan item sesuai urutan grup dengan hitungan per grup", () => {
    render(<Uji awal={[1]} groupBy={(item) => item.klasifikasi} groups={groups} />);

    const grup = screen.getAllByRole("group");
    expect(grup.map((g) => g.querySelector("legend").textContent)).toEqual([
      "Umum (0/2 dipilih)",
      "Pribadi (1/2 dipilih)",
      "Sensitif (0/1 dipilih)",
    ]);
    expect(within(grup[2]).getByLabelText("No KTP")).toBeInTheDocument();

    // Grup tanpa hasil pencarian disembunyikan
    cari("ktp");
    expect(screen.getAllByRole("group")).toHaveLength(1);
  });

  it("mode hanya lihat: centang dan tombol pilih semua tidak tersedia, pencarian tetap bisa", () => {
    render(<Uji awal={[1, 2]} disabled />);

    screen.getAllByRole("checkbox").forEach((kotak) => expect(kotak).toBeDisabled());
    expect(screen.queryByRole("button", { name: /Pilih semua/ })).not.toBeInTheDocument();

    cari("nip");
    expect(screen.getAllByRole("checkbox")).toHaveLength(1);
  });

  it("penanda tampil di samping label tanpa mengubah nama checkbox", () => {
    render(<ChecklistPicker items={[{ id: 1, label: "NIP", penanda: <span>Sedang</span> }]} selected={[]} onChange={() => {}} />);

    const centang = screen.getByRole("checkbox", { name: "NIP" });
    expect(centang.closest("label")).toHaveTextContent("NIPSedang");
  });
});
