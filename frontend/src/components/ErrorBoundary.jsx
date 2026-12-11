import { Component } from "react";
import ErrorPage from "./ErrorPage";

// Galat render yang tidak tertangani → halaman 500 umum (SCR-20), bukan layar putih.
// MainLayout memberi key = path sehingga pindah halaman memulihkan tampilan.
// Detail galat tidak ditampilkan ke pengguna (bisa memuat data).
export default class ErrorBoundary extends Component {
  state = { galat: false };

  static getDerivedStateFromError() {
    return { galat: true };
  }

  render() {
    if (this.state.galat) {
      return <ErrorPage code="500" description={this.props.description} />;
    }

    return this.props.children;
  }
}
