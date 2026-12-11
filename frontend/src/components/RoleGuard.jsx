import { Outlet, useOutletContext } from "react-router-dom";
import { useTranslation } from "react-i18next";
import ErrorPage from "./ErrorPage";

export default function RoleGuard({ roles }) {
  const konteks = useOutletContext();
  const { t } = useTranslation();

  if (!roles.includes(konteks.user.role)) {
    return <ErrorPage code="403" description={t("error.tidakBerwenang")} />;
  }

  return <Outlet context={konteks} />;
}
