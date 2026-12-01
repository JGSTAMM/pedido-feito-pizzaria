import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';
import path from 'path';

export default defineConfig({
    plugins: [react()],
    resolve: {
        alias: {
            '@': path.resolve(import.meta.dirname, 'resources/js'),
        },
    },
    test: {
        include: ['resources/js/**/*.{test,spec}.{js,jsx,ts,tsx}'],
        exclude: ['node_modules/**', 'tests/e2e/**'],
        environment: 'jsdom',
        setupFiles: ['./resources/js/test/setupTests.js'],
        css: true,
        globals: true,
        clearMocks: true,
    },
});
