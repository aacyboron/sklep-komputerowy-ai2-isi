import { defineConfig } from 'vite';
export default defineConfig({
    publicDir: false,
    build: { outDir: '../backend/public/spa', emptyOutDir: true },
    server: { proxy: { '/api': 'http://localhost:8000', '/images': 'http://localhost:8000' } },
});
