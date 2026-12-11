import React, { Suspense } from "react";
import { Routes, Route } from "react-router-dom";
import { useTranslation } from "react-i18next";
import Loading from "./components/Loading";
import ProtectedRoute from "./components/ProtectedRoute";
import RoleGuard from "./components/RoleGuard";
import ErrorPage from "./components/ErrorPage";
import MainLayout from "./layouts/MainLayout";
import AuthLayout from "./layouts/AuthLayout";

const Login = React.lazy(() => import("./pages/auth/Login"));
const Beranda = React.lazy(() => import("./pages/Beranda"));
const Rekap = React.lazy(() => import("./pages/Rekap"));
const Divisi = React.lazy(() => import("./pages/Divisi"));
const Pengguna = React.lazy(() => import("./pages/Pengguna"));
const Kolom = React.lazy(() => import("./pages/Kolom"));
const JenisData = React.lazy(() => import("./pages/JenisData"));
const Dataset = React.lazy(() => import("./pages/Dataset"));
const DatasetUnggah = React.lazy(() => import("./pages/DatasetUnggah"));
const DatasetDetail = React.lazy(() => import("./pages/DatasetDetail"));
const PemberianAkses = React.lazy(() => import("./pages/PemberianAkses"));
const PemberianAksesForm = React.lazy(() => import("./pages/PemberianAksesForm"));
const DataSaya = React.lazy(() => import("./pages/DataSaya"));
const RiwayatUnduhan = React.lazy(() => import("./pages/RiwayatUnduhan"));
const Pernyataan = React.lazy(() => import("./pages/Pernyataan"));
const AuditLog = React.lazy(() => import("./pages/AuditLog"));
const GantiPassword = React.lazy(() => import("./pages/auth/GantiPassword"));
const Katalog = React.lazy(() => import("./pages/Katalog"));
const PermintaanSaya = React.lazy(() => import("./pages/PermintaanSaya"));
const KotakPermintaan = React.lazy(() => import("./pages/KotakPermintaan"));
const PermintaanDetail = React.lazy(() => import("./pages/PermintaanDetail"));
const Kamus = React.lazy(() => import("./pages/Kamus"));
const Anomali = React.lazy(() => import("./pages/Anomali"));
const Bantuan = React.lazy(() => import("./pages/Bantuan"));

export default function App() {
  const { t } = useTranslation();

  return (
    <Suspense fallback={<Loading />}>
      <Routes>
        <Route element={<ProtectedRoute />}>
          <Route element={<MainLayout />}>
            <Route path="/" element={<Beranda />} />
            <Route path="/ganti-password" element={<GantiPassword />} />
            <Route path="/riwayat-unduhan" element={<RiwayatUnduhan />} />
            <Route path="/bantuan" element={<Bantuan />} />

            <Route element={<RoleGuard roles={["admin_hr", "pimpinan"]} />}>
              <Route path="/divisi" element={<Divisi />} />
              <Route path="/dataset" element={<Dataset />} />
              <Route path="/dataset/:id" element={<DatasetDetail />} />
              <Route path="/pemberian-akses" element={<PemberianAkses />} />
              <Route path="/pernyataan" element={<Pernyataan />} />
              <Route path="/audit-log" element={<AuditLog />} />
              <Route path="/rekap" element={<Rekap />} />
              <Route path="/anomali" element={<Anomali />} />
              <Route path="/permintaan" element={<KotakPermintaan />} />
              <Route path="/permintaan/:id" element={<PermintaanDetail />} />
            </Route>

            <Route element={<RoleGuard roles={["pic_divisi"]} />}>
              <Route path="/data-saya" element={<DataSaya />} />
              <Route path="/katalog" element={<Katalog />} />
              <Route path="/permintaan-saya" element={<PermintaanSaya />} />
            </Route>

            <Route element={<RoleGuard roles={["admin_hr"]} />}>
              <Route path="/pengguna" element={<Pengguna />} />
              <Route path="/kolom" element={<Kolom />} />
              <Route path="/jenis-data" element={<JenisData />} />
              <Route path="/kamus" element={<Kamus />} />
              <Route path="/dataset/unggah" element={<DatasetUnggah />} />
              <Route path="/pemberian-akses/baru" element={<PemberianAksesForm />} />
              <Route path="/pemberian-akses/:id/ubah" element={<PemberianAksesForm />} />
            </Route>
          </Route>
        </Route>

        <Route element={<AuthLayout />}>
          <Route path="/login" element={<Login />} />
        </Route>

        <Route path="*" element={<ErrorPage code="404" description={t("error.tidakDitemukan")} />} />
      </Routes>
    </Suspense>
  );
}