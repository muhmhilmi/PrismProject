import { describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen } from "@testing-library/react";
import ConfirmDialog from "../components/ConfirmDialog";

const renderDialog = (props = {}) =>
  render(
    <ConfirmDialog open title="Nonaktifkan Akun" message="Nonaktifkan akun Budi?" confirmText="Nonaktifkan"
      onConfirm={() => {}} onCancel={() => {}} {...props} />
  );

describe("ConfirmDialog", () => {
  it("menjalankan aksi saat dikonfirmasi dan membatalkan saat Batal diklik", () => {
    const onConfirm = vi.fn();
    const onCancel = vi.fn();
    renderDialog({ onConfirm, onCancel });

    expect(screen.getByText("Nonaktifkan akun Budi?")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Nonaktifkan" }));
    fireEvent.click(screen.getByRole("button", { name: "Batal" }));

    expect(onConfirm).toHaveBeenCalledOnce();
    expect(onCancel).toHaveBeenCalledOnce();
  });

  it("mengunci tombol dan menampilkan proses selama aksi berjalan", () => {
    renderDialog({ busy: true });

    expect(screen.getByRole("button", { name: "Memproses..." })).toBeDisabled();
    expect(screen.getByRole("button", { name: "Batal" })).toBeDisabled();
  });

  it("requireReason: alasan 10–500 karakter wajib, dikirim terpangkas, dan kosong lagi saat dibuka ulang", () => {
    const onConfirm = vi.fn();
    const { rerender } = renderDialog({ requireReason: true, onConfirm });
    const tombol = () => screen.getByRole("button", { name: "Nonaktifkan" });

    expect(tombol()).toBeDisabled();
    fireEvent.change(screen.getByLabelText("Alasan"), { target: { value: "  terlalu  " } });
    expect(tombol()).toBeDisabled();
    fireEvent.change(screen.getByLabelText("Alasan"), { target: { value: "  Akun dipakai bersama.  " } });
    fireEvent.click(tombol());
    expect(onConfirm).toHaveBeenCalledWith("Akun dipakai bersama.");

    const props = { title: "Nonaktifkan Akun", message: "x", confirmText: "Nonaktifkan", requireReason: true, onConfirm, onCancel: () => {} };
    rerender(<ConfirmDialog open={false} {...props} />);
    rerender(<ConfirmDialog open {...props} />);
    expect(screen.getByLabelText("Alasan")).toHaveValue("");
  });
});
