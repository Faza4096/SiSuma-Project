@extends('layouts.sisurat')

@section('judul', 'Retensi & Usul Musnah')
@section('subjudul', 'Arsip yang masa retensinya habis, usul musnah, dan berita acaranya.')

@section('isi')
    <form method="GET" class="gov-card mb-4 p-4">
        <div class="grid gap-3 md:grid-cols-[1fr_auto]">
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                    <x-icon name="search" class="h-4 w-4" />
                </span>
                <label for="cari" class="sr-only">Cari arsip siap musnah</label>
                <input id="cari" name="cari" value="{{ request('cari') }}"
                       placeholder="Cari nomor agenda, nomor surat, atau perihal…" class="gov-input pl-9">
            </div>
            <div class="flex gap-2">
                <button class="gov-btn"><x-icon name="filter" class="h-4 w-4" /> Terapkan</button>
                @if (request('cari'))
                    <a href="{{ route('retensi.index') }}" class="gov-btn-outline">Reset</a>
                @endif
            </div>
        </div>
    </form>

    @if ($siap->total() === 0)
        <div class="gov-card mb-6 px-6 py-10 text-center">
            <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                <x-icon name="calendar" class="h-6 w-6" />
            </span>
            <p class="mt-3 text-sm font-semibold text-slate-600">Belum ada arsip yang siap dimusnahkan</p>
            <p class="mt-1 text-xs text-slate-500">
                Arsip masuk daftar ini setelah tanggal retensinya berakhir. Tetapkan kategori retensi pada
                <a href="{{ route('klasifikasi.index') }}" class="font-semibold text-gov-700 hover:underline">Klasifikasi</a>.
            </p>
        </div>
    @else
        <form method="POST" action="{{ route('retensi.store') }}" x-data="{ semua: false }" class="gov-card mb-6 overflow-hidden">
            @csrf

            <div class="gov-card-head">
                <div>
                    <p class="gov-card-title">Arsip Siap Musnah</p>
                    <p class="mt-0.5 text-xs text-slate-500">{{ $siap->total() }} arsip melewati masa retensi</p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="gov-table-w1040 divide-y divide-slate-100">
                    <thead class="bg-slate-50/70">
                        <tr>
                            <th class="gov-th w-[44px]">
                                <input type="checkbox" class="rounded border-slate-300 text-gov-700 focus:ring-gov-500"
                                       x-model="semua" aria-label="Pilih semua arsip"
                                       x-on:change="document.querySelectorAll('.pilih-arsip').forEach(c => { if (!c.disabled) c.checked = semua })">
                            </th>
                            <th class="gov-th w-[140px]">No. Agenda</th>
                            <th class="gov-th">Perihal &amp; Nomor Surat</th>
                            <th class="gov-th w-[168px]">Pengirim</th>
                            <th class="gov-th w-[150px]">Klasifikasi</th>
                            <th class="gov-th w-[150px]">Retensi</th>
                            <th class="gov-th w-[120px]">Berakhir</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($siap as $s)
                            <tr class="hover:bg-slate-50/70">
                                <td class="gov-td">
                                    <input type="checkbox" name="ids[]" value="{{ $s->id }}"
                                           class="pilih-arsip rounded border-slate-300 text-gov-700 focus:ring-gov-500"
                                           aria-label="Pilih {{ $s->no_agenda }}">
                                </td>
                                <td class="gov-td whitespace-nowrap font-mono text-xs font-semibold tabular-nums text-gov-800">
                                    {{ $s->no_agenda }}
                                </td>
                                <td class="gov-td">
                                    <a href="{{ route('surat-masuk.show', $s) }}" class="font-semibold text-slate-800 hover:text-gov-700">{{ $s->perihal }}</a>
                                    <p class="mt-0.5 font-mono text-xs text-slate-500">{{ $s->no_surat }}</p>
                                </td>
                                <td class="gov-td text-xs leading-snug">{{ $s->instansi?->nama ?? '-' }}</td>
                                <td class="gov-td text-xs">{{ $s->klasifikasi?->kode ?? '-' }}</td>
                                <td class="gov-td">
                                    <x-badge :value="$s->retensi_kategori" type="retensi" />
                                    <p class="mt-1 text-[11px] text-slate-500">{{ $s->retensiLabel() }}</p>
                                </td>
                                <td class="gov-td whitespace-nowrap text-xs tabular-nums text-red-700">
                                    {{ $s->retensi_sampai?->translatedFormat('d M Y') ?? '-' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($siap->hasPages())
                <div class="border-t border-slate-100 px-5 py-3">{{ $siap->links() }}</div>
            @endif

            <div class="grid gap-3 border-t border-slate-100 bg-slate-50/60 p-5 md:grid-cols-[12rem_1fr_auto]">
                <div>
                    <label class="gov-label" for="tanggal">Tanggal Usul</label>
                    <input type="date" id="tanggal" name="tanggal" required
                           value="{{ old('tanggal', now()->toDateString()) }}" class="gov-input">
                </div>
                <div>
                    <label class="gov-label" for="keterangan">Keterangan</label>
                    <input id="keterangan" name="keterangan" value="{{ old('keterangan') }}"
                           placeholder="Dasar usul, mis. JRA Kabupaten Bogor" class="gov-input">
                </div>
                <div class="flex items-end">
                    <button class="gov-btn w-full md:w-auto">
                        <x-icon name="check" class="h-4 w-4" /> Buat Usul Musnah
                    </button>
                </div>
            </div>
        </form>
    @endif

    <div class="gov-card overflow-hidden">
        <div class="gov-card-head">
            <p class="gov-card-title">Usul Musnah</p>
            <p class="text-xs text-slate-500">{{ $usul->total() }} usul</p>
        </div>

        <div class="overflow-x-auto">
            <table class="gov-table-w820 divide-y divide-slate-100">
                <thead class="bg-slate-50/70">
                    <tr>
                        <th class="gov-th w-[196px]">Nomor Usul</th>
                        <th class="gov-th w-[148px]">Tanggal</th>
                        <th class="gov-th w-[96px]">Arsip</th>
                        <th class="gov-th w-[148px]">Status</th>
                        <th class="gov-th">Dibuat Oleh</th>
                        <th class="gov-th w-[88px] pr-5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($usul as $u)
                        <tr class="hover:bg-slate-50/70">
                            <td class="gov-td font-mono text-xs font-semibold text-gov-800">{{ $u->nomor }}</td>
                            <td class="gov-td whitespace-nowrap text-xs tabular-nums">{{ $u->tanggal?->translatedFormat('d M Y') }}</td>
                            <td class="gov-td text-xs tabular-nums">{{ $u->item_count }} berkas</td>
                            <td class="gov-td"><x-badge :value="$u->status" /></td>
                            <td class="gov-td text-xs">{{ $u->pembuat?->name ?? '-' }}</td>
                            <td class="gov-td pr-5">
                                <div class="flex items-center justify-end">
                                    <a href="{{ route('retensi.show', $u) }}" class="rounded-md p-1.5 text-slate-500 hover:bg-gov-50 hover:text-gov-700" title="Lihat usul">
                                        <x-icon name="eye" class="h-4 w-4" />
                                    </a>
                                    @if ($u->sudahDitetapkan())
                                        <a href="{{ route('retensi.berita-acara', $u) }}" target="_blank"
                                           class="rounded-md p-1.5 text-slate-500 hover:bg-gov-50 hover:text-gov-700" title="Berita acara">
                                            <x-icon name="print" class="h-4 w-4" />
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-12 text-center text-sm text-slate-500">
                                Belum ada usul musnah.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($usul->hasPages())
            <div class="border-t border-slate-100 px-5 py-3">{{ $usul->links() }}</div>
        @endif
    </div>
@endsection
