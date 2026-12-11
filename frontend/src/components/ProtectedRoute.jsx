import { useEffect, useState } from "react";
import { Navigate, Outlet, useLocation } from "react-router-dom";
import { authAPI } from "../services/authAPI";
import Loading from "./Loading";

const HALAMAN_GANTI_PASSWORD = "/ganti-password";

export default function ProtectedRoute() {
  const [user, setUser] = useState(null);
  const [status, setStatus] = useState("checking");
  const { pathname } = useLocation();

  useEffect(() => {
    authAPI
      .me()
      .then((data) => {
        setUser(data);
        setStatus("ok");
      })
      .catch(() => setStatus("guest"));
  }, []);

  if (status === "checking") return <Loading />;
  if (status === "guest") return <Navigate to="/login" replace />;

  // Akun baru/hasil reset wajib ganti password dulu (BR-015); halaman lain akan ditolak backend
  if (user.must_change_password && pathname !== HALAMAN_GANTI_PASSWORD) {
    return <Navigate to={HALAMAN_GANTI_PASSWORD} replace />;
  }

  // setUser diteruskan agar halaman (mis. ganti password) bisa memperbarui data user
  return <Outlet context={{ user, setUser }} />;
}
