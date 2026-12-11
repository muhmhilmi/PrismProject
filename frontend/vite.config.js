import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";
import tailwindcss from "@tailwindcss/vite";

export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    proxy: {
      "/api": "http://127.0.0.1:8000",
      "/sanctum": "http://127.0.0.1:8000",
    },
  },
  // Vitest: test komponen & service berjalan di DOM tiruan (jsdom)
  test: {
    environment: "jsdom",
    setupFiles: "./src/__tests__/setup.js",
  },
});