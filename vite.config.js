import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
    publicDir: false,
    plugins: [
        react(),
        {
            name: 'cloudview-no-import-meta',
            renderChunk(code) {
                if (!code.includes('import.meta')) {
                    return null;
                }

                return {
                    code: code.replaceAll('import.meta', 'globalThis.__cloudviewImportMeta'),
                    map: null,
                };
            },
        },
    ],
    build: {
        outDir: 'public',
        emptyOutDir: true,
        sourcemap: false,
        cssCodeSplit: false,
        assetsInlineLimit: 1024 * 1024,
        rollupOptions: {
            input: 'resources/js/bootstrap.jsx',
            output: {
                format: 'iife',
                name: 'CloudView',
                inlineDynamicImports: true,
                banner: 'globalThis.__cloudviewImportMeta = globalThis.__cloudviewImportMeta || { url: "", env: {} };',
                entryFileNames: 'js/app.js',
                assetFileNames: (assetInfo) => {
                    const name = assetInfo.names?.[0] || assetInfo.name || '';

                    if (name.endsWith('.css')) {
                        return 'css/app.css';
                    }

                    return 'assets/[name][extname]';
                },
            },
        },
    },
});
