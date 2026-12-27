import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

function syncPdfJsWorker() {
    const sourcePath = path.resolve(__dirname, 'node_modules/pdfjs-dist/build/pdf.worker.min.mjs');
    const targetDir = path.resolve(__dirname, 'public/vendor/pdfjs');
    const targetPath = path.resolve(targetDir, 'pdf.worker.min.js');

    if (!fs.existsSync(sourcePath)) {
        return;
    }

    fs.mkdirSync(targetDir, { recursive: true });

    let needsCopy = !fs.existsSync(targetPath);
    if (!needsCopy) {
        const srcStat = fs.statSync(sourcePath);
        const dstStat = fs.statSync(targetPath);
        needsCopy = srcStat.size !== dstStat.size || srcStat.mtimeMs > dstStat.mtimeMs;
    }

    if (needsCopy) {
        fs.copyFileSync(sourcePath, targetPath);
    }
}

function pdfJsWorkerPlugin() {
    return {
        name: 'reo-sync-pdfjs-worker',
        buildStart() {
            syncPdfJsWorker();
        },
        configureServer() {
            syncPdfJsWorker();
        },
        closeBundle() {
            syncPdfJsWorker();
        },
    };
}

export default defineConfig({
    plugins: [
        pdfJsWorkerPlugin(),
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            publicDirectory: 'public',
            buildDirectory: 'build',
            refresh: true,
        }),
        tailwindcss(),
    ],
    build: {
        outDir: 'public/build',
        emptyOutDir: true,
        manifest: 'manifest.json',
        target: 'es2022',
        sourcemap: false,
        rollupOptions: {
            output: {
                manualChunks(id) {
                    if (id.includes('node_modules/pdfjs-dist')) {
                        return 'vendor-pdf';
                    }
                    if (
                        id.includes('node_modules/docx-preview') ||
                        id.includes('node_modules/jszip') ||
                        id.includes('node_modules/pako')
                    ) {
                        return 'vendor-docx';
                    }
                    if (id.includes('node_modules/chart.js') || id.includes('node_modules/@kurkle')) {
                        return 'vendor-charts';
                    }
                    if (id.includes('node_modules/alpinejs') || id.includes('node_modules/@alpinejs')) {
                        return 'vendor-alpine';
                    }
                    if (id.includes('node_modules/axios')) {
                        return 'vendor-http';
                    }
                },
            },
        },
    },
    worker: {
        format: 'es',
    },
    server: {
        watch: {
            usePolling: true,
        },
    },
});
