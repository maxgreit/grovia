import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";

// Lokaal stuurt de dev-server /api door naar FastAPI op poort 8000.
export default defineConfig({
  plugins: [react()],
  server: { proxy: { "/api": "http://localhost:8000" } },
});
