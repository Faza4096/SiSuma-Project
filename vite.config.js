import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    // Vite bawaan mendengarkan "localhost" yang di Windows dapat terikat ke IPv6
    // ([::1]). Chrome menolak "http://[::1]:5173" sebagai sumber CSP sehingga CSS
    // dan JS dev tidak termuat. Paksa IPv4 agar cocok dengan CSP dan alamat app.
    server: {
        host: '127.0.0.1',
        port: 5173,
        strictPort: true,
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
});
