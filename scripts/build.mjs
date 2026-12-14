/**
 * Pelari build produksi.
 *
 * Vite 8 memakai bundler native. Memori bundler native berada di luar heap V8,
 * jadi batas heap Node tidak menolong. Di mesin dengan memori bebas tipis,
 * alokator native bisa gagal sesaat dengan pesan "memory allocation of N bytes
 * failed" walaupun heap JavaScript masih longgar. Karena itu build diulang
 * sekali setelah jeda singkat.
 */

import { spawn } from 'node:child_process';
import { setTimeout as sleep } from 'node:timers/promises';

const MEMORY_ERROR = /memory allocation of \d+ bytes failed|JavaScript heap out of memory/i;

function build() {
    const child = spawn(process.execPath, ['node_modules/vite/bin/vite.js', 'build'], {
        stdio: ['inherit', 'pipe', 'pipe'],
    });

    let output = '';
    child.stdout.on('data', (chunk) => {
        process.stdout.write(chunk);
        output += chunk;
    });
    child.stderr.on('data', (chunk) => {
        process.stderr.write(chunk);
        output += chunk;
    });
    child.on('error', (error) => {
        process.stderr.write(`${error.message}\n`);
        output += error.message;
    });

    return new Promise((resolve) => child.on('close', (code) => resolve({ code: code ?? 1, output })));
}

let result = await build();

if (result.code !== 0 && MEMORY_ERROR.test(result.output)) {
    console.warn('\nBuild gagal karena memori sistem habis. Mencoba sekali lagi.');
    await sleep(3000);
    result = await build();
}

process.exitCode = result.code;
