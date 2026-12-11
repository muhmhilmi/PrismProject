import api from "./api";

export const authAPI = {
  async login(data) {
    await api.get("/sanctum/csrf-cookie");
    const response = await api.post("/api/login", data);
    return response.data;
  },

  async me() {
    const response = await api.get("/api/user");
    return response.data;
  },

  async logout() {
    await api.post("/api/logout");
  },

  // Mengembalikan data user terbaru (must_change_password sudah false)
  async gantiPassword(data) {
    const response = await api.put("/api/user/password", data);
    return response.data;
  },
};