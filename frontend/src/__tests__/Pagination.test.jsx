import { describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen } from "@testing-library/react";
import Pagination from "../components/Pagination";

const meta = (halaman, total = 60) => ({
  current_page: halaman,
  last_page: Math.ceil(total / 25),
  from: (halaman - 1) * 25 + 1,
  to: Math.min(halaman * 25, total),
  total,
});

describe("Pagination", () => {
  it("menampilkan rentang data yang sedang dilihat", () => {
    render(<Pagination meta={meta(2)} onPageChange={() => {}} />);

    expect(screen.getByText("26–50 dari 60")).toBeInTheDocument();
  });

  it("menonaktifkan tombol Sebelumnya di halaman pertama dan Berikutnya di halaman terakhir", () => {
    const { rerender } = render(<Pagination meta={meta(1)} onPageChange={() => {}} />);
    expect(screen.getByRole("button", { name: "Sebelumnya" })).toBeDisabled();
    expect(screen.getByRole("button", { name: "Berikutnya" })).toBeEnabled();

    rerender(<Pagination meta={meta(3)} onPageChange={() => {}} />);
    expect(screen.getByRole("button", { name: "Berikutnya" })).toBeDisabled();
  });

  it("meminta halaman berikutnya dan sebelumnya", () => {
    const onPageChange = vi.fn();
    render(<Pagination meta={meta(2)} onPageChange={onPageChange} />);

    fireEvent.click(screen.getByRole("button", { name: "Berikutnya" }));
    fireEvent.click(screen.getByRole("button", { name: "Sebelumnya" }));

    expect(onPageChange.mock.calls).toEqual([[3], [1]]);
  });

  it("tidak tampil bila tidak ada data", () => {
    const { container } = render(<Pagination meta={meta(1, 0)} onPageChange={() => {}} />);

    expect(container).toBeEmptyDOMElement();
  });
});
