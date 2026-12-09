import { defineConfig } from 'vite';
import legacy from '@vitejs/plugin-legacy';
import { resolve } from 'path';

export default defineConfig({
  plugins: [
    legacy({
      targets: ['> 0.5%', 'last 2 versions', 'not dead', 'not IE 11'],
    }),
  ],
  // Build directly into the plugin's asset directories.
  // emptyOutDir:false prevents Vite wiping PHP files adjacent to the outputs.
  root: resolve(__dirname, 'src'),
  publicDir: false,
  build: {
    outDir: resolve(__dirname, '.'),
    emptyOutDir: false,
    sourcemap: process.env.NODE_ENV !== 'production',
    rollupOptions: {
      input: {
        'bandhan-community': resolve(__dirname, 'src/main.js'),
        admin: resolve(__dirname, 'src/admin.js'),
      },
      output: {
        entryFileNames: (chunk) => {
          if (chunk.name === 'admin') return 'admin/assets/js/admin.js';
          return 'public/assets/js/[name].js';
        },
        chunkFileNames: 'public/assets/js/chunks/[name].js',
        assetFileNames: (info) => {
          if (info.name?.endsWith('.css')) {
            if (info.originalFileNames?.some(f => f.includes('admin'))) {
              return 'admin/assets/css/[name][extname]';
            }
            return 'public/assets/css/[name][extname]';
          }
          return 'public/assets/[name][extname]';
        },
      },
    },
  },
  resolve: {
    alias: {
      '@': resolve(__dirname, 'src'),
    },
  },
});
