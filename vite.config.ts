import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

export default defineConfig({
  plugins: [
    laravel({ input: ['resources/css/app.css', 'resources/js/main.tsx'], refresh: true }),
    react(),
  ],
  server: { port: 7281, strictPort: true, watch: { ignored: ['**/storage/framework/views/**'] } },
});
