@extends('layouts.sisurat')

@section('judul', 'Register')
@section('subjudul', 'Buku register surat masuk dan status tindak lanjut tiap unit kerja.')

@section('aksi')
    <a href="{{ route('register.ekspor', request()->query()) }}" class="gov-btn-outline">
        <x-icon name="download" class="h-4 w-4" /> Ekspor Excel
    </a>
    <a href="{{ route('laporan.tindak-lanjut') }}" class="gov-btn-outline">
        <x-icon name="chart" class="h-4 w-4" /> Laporan Tindak Lanjut
    </a>
@endsection

@section('isi')
    @if ($menunggu['masuk']->isNotEmpty())
        <section class="gov-card mb-4">
            <div class="gov-card-head">
                <div class="min-w-0">
                    <p class="gov-eyebrow">Menunggu register</p>
                    <p class="mt-0.5 text-xs text-slate-500">Surat yang baru dicatat langsung masuk antrean ini.</p>
                </div>
                <span class="shrink-0 rounded-full bg-gold-50 px-2.5 py-1 text-[11px] font-semibold text-gold-700 ring-1 ring-inset ring-gold-200">
                    {{ $menunggu['total'] }} surat
                </span>
            </div>
            <div class="divide-y divide-slate-100">
                @foreach ($menunggu['masuk'] as $m)
                    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-slate-800">{{ $m->perihal }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                {{ $m->no_agenda }} · {{ $m->instansi?->nama }}
                                · diterima {{ $m->tgl_diterima?->translatedFormat('d M Y') }}
                            </p>
                        </div>
                        <div class="flex shrink-0 gap-2">
                            <a href="{{ route('surat-masuk.show', $m) }}" class="gov-btn-outline !px-3 !py-1.5 text-xs">Buka</a>
                            @can('register', $m)
                                <a href="{{ route('register.form', $m) }}" class="gov-btn !px-3 !py-1.5 text-xs">Register</a>
                            @endcan
                        </div>
                    </div>
                @endforeach
            </div>

            @if ($menunggu['total'] > $menunggu['masuk']->count())
                <div class="border-t border-slate-100 px-5 py-3">
                    <a href="{{ route('surat-masuk.index', ['status' => 'diterima']) }}" class="text-xs font-semibold text-gov-700 hover:underline">
                        Lihat semua {{ $menunggu['total'] }} surat masuk menunggu register
                    </a>
                </div>
            @endif
        </section>
    @endif

    <form method="GET" class="gov-card mb-4 p-4">
        <div class="grid grid-cols-2 gap-3 md:grid-cols-[1fr_14rem_12rem_auto]">
            <div class="relative col-span-2 md:col-span-1">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                    <x-icon name="search" class="h-4 w-4" />
                </span>
                <input name="cari" value="{{ request('cari') }}" placeholder="Cari instruksi, agenda, atau perihal…" class="gov-input pl-9">
            </div>
            <select name="unit" class="gov-input" x-on:change="$el.form.requestSubmit()">
                <option value="">Semua unit tujuan</option>
                @foreach ($units as $u)
                    <option value="{{ $u->id }}" @selected(request('unit') == $u->id)>{{ $u->nama }}</option>
                @endforeach
            </select>
            <select name="status" class="gov-input" x-on:change="$el.form.requestSubmit()">
                <option value="">Semua tindak lanjut</option>
                @foreach (App\Models\DisposisiTujuan::STATUS as $nilai => $label)
                    <option value="{{ $nilai }}" @selected(request('status') === $nilai)>{{ $label }}</option>
                @endforeach
            </select>
            <div class="col-span-2 flex gap-2 md:col-span-1">
                <button class="gov-btn w-full md:w-auto"><x-icon name="filter" class="h-4 w-4" /> Terapkan</button>
                @if (request()->hasAny(['cari', 'unit', 'status']))
                    <a href="{{ route('register.index') }}" class="gov-btn-outline">Reset</a>
                @endif
            </div>
        </div>
    </form>

    <form id="cetak-massal" method="GET" action="{{ route('register.cetak') }}"
          x-data="{ jumlah: 0, blanko: '0', cakupan: 'halaman', total: {{ $items->total() }} }"
          x-on:change.document="jumlah = document.querySelectorAll('.pilih-register:checked').length"
          class="mb-3 border border-slate-200 bg-white">
        {{-- Filter ikut dikirim agar cakupan "semua hasil filter" sama dengan daftar yang terlihat. --}}
        @foreach (['cari', 'unit', 'status'] as $filter)
            @if (request($filter))
                <input type="hidden" name="{{ $filter }}" value="{{ request($filter) }}">
            @endif
        @endforeach

        <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
            <label class="flex items-center gap-2 text-xs text-slate-600">
                <input type="checkbox" class="rounded border-slate-300 text-gov-700 focus:ring-gov-500"
                       onclick="document.querySelectorAll('.pilih-register').forEach(c => c.checked = this.checked)">
                Pilih semua di halaman ini
            </label>
            {{-- Di layar lebar kontrol mengisi sisa baris dan rata kanan, sejajar tepi form. --}}
            <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:grow sm:justify-end">
                <select name="cakupan" x-model="cakupan" aria-label="Cakupan cetak"
                        class="gov-input !py-1.5 !text-xs w-full sm:!w-auto">
                    <option value="halaman">Halaman ini ({{ $items->count() }} kartu)</option>
                    {{-- Cakupan semua dinonaktifkan bila hasil filter melebihi batas satu PDF,
                         supaya pengguna tidak baru tahu setelah menekan Unduh. --}}
                    <option value="semua" @disabled($items->total() > $maksCetak)>
                        Semua hasil filter ({{ $items->total() }} kartu)
                    </option>
                </select>
                <select id="cetak-mode" name="blanko" x-model="blanko" aria-label="Mode cetak"
                        class="gov-input !py-1.5 !text-xs w-full sm:!w-auto">
                    <option value="0">Kartu lengkap</option>
                    <option value="1">Isian blanko (form instansi)</option>
                </select>
                {{-- Hitungan centang hanya berarti untuk cakupan halaman; pada cakupan semua
                     jumlahnya sudah tertulis di pilihan select. Tanpa JS tetap tampil. --}}
                <span x-show="cakupan === 'halaman'" class="shrink-0 text-xs text-slate-500" aria-live="polite">
                    <span class="font-semibold text-slate-700" x-text="jumlah">0</span> kartu dipilih
                </span>
                <button x-bind:disabled="cakupan === 'semua' ? total === 0 : jumlah === 0"
                        class="gov-btn-outline flex-1 whitespace-nowrap !px-3 !py-1.5 text-xs disabled:cursor-not-allowed disabled:opacity-50 sm:flex-none">
                    <x-icon name="download" class="h-4 w-4" /> Unduh PDF
                </button>
            </div>
        </div>

        {{-- Batas disebut di dekat pilihan cakupan, jadi pengguna tahu sebelum menekan Unduh. --}}
        <p class="border-t border-slate-100 px-4 py-2 text-[11px] leading-relaxed text-slate-500">
            Maksimal {{ $maksCetak }} kartu per PDF; "Semua hasil filter" nonaktif bila hasil
            lebih banyak.
        </p>

        @if ($instansi->blankoGeserX() == 0.0 && $instansi->blankoGeserY() == 0.0)
            {{-- Peringatan tidak bergantung pada Alpine: tanpa JS ia tetap tampil, dan Alpine
                 hanya menyembunyikannya saat mode kartu lengkap dipilih. --}}
            <div x-bind:class="blanko === '1' ? '' : 'hidden'"
                 class="flex items-start gap-2 border-t border-gold-200 bg-gold-50 px-4 py-2.5 text-xs leading-relaxed text-gold-800">
                <x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" />
                <p>
                    Posisi isian belum disetel (geseran 0 mm). Cetak 1 lembar uji di
                    <a href="{{ route('register.kalibrasi') }}" target="_blank" class="font-semibold underline">halaman uji kalibrasi</a>,
                    lalu atur selisihnya di
                    <a href="{{ route('pengaturan.cetak.edit') }}" class="font-semibold underline">Posisi Cetak</a>.
                </p>
            </div>
        @endif
    </form>

    <div class="space-y-4">
        @forelse ($items as $d)
            <div class="gov-card">
                <div class="gov-card-head">
                    <div class="flex min-w-0 items-start gap-3">
                        <input type="checkbox" form="cetak-massal" name="ids[]" value="{{ $d->id }}"
                               class="pilih-register mt-1 rounded border-slate-300 text-gov-700 focus:ring-gov-500"
                               aria-label="Pilih register {{ $d->nomorSurat() }}">
                        <div class="min-w-0">
                            <a href="{{ $d->tautanSurat() }}" class="font-semibold text-slate-800 hover:text-gov-700">
                                {{ $d->perihal() }}
                            </a>
                            <p class="mt-0.5 text-xs text-slate-500">
                                {{ $d->nomorSurat() }} · {{ $d->asal() }}
                            </p>
                        </div>
                    </div>
                    {{-- Di HP: lencana batas di baris sendiri, tombol aksi menyusul di bawahnya.
                         Di layar lebar: lencana dan tombol sebaris di kanan kepala kartu.
                         Jumlah tombol mengikuti izin (Kartu selalu ada; PDF dan Isian bila boleh unduh). --}}
                    <div class="ml-auto flex w-full flex-col items-stretch gap-2 sm:w-auto sm:flex-row sm:flex-wrap sm:items-center">
                        @if ($d->tgl_penyelesaian)
                            <span class="self-start rounded-full px-2.5 py-1 text-[11px] font-semibold ring-1 ring-inset {{ $d->sudahLewatBatas() ? 'bg-red-50 text-red-700 ring-red-200' : 'bg-gold-50 text-gold-700 ring-gold-200' }} sm:self-auto">
                                Batas {{ $d->tgl_penyelesaian->translatedFormat('d M Y') }}
                            </span>
                        @endif
                        <div class="flex flex-wrap items-center gap-2 sm:contents">
                            <a href="{{ route('register.kartu', $d) }}" target="_blank" class="gov-btn-outline whitespace-nowrap !px-3 !py-1.5 text-xs">
                                <x-icon name="print" class="h-4 w-4" /> Kartu
                            </a>
                            @can('unduhKartu', $d)
                                <a href="{{ route('register.pdf', $d) }}" class="gov-btn-outline whitespace-nowrap !px-3 !py-1.5 text-xs">
                                    <x-icon name="download" class="h-4 w-4" /> PDF
                                </a>
                                <a href="{{ route('register.kartu', ['disposisi' => $d, 'blanko' => 1]) }}"
                                   target="_blank"
                                   title="Cetak isian saja di atas form register instansi yang sudah tercetak"
                                   class="gov-btn-outline whitespace-nowrap !px-3 !py-1.5 text-xs">
                                    <x-icon name="print" class="h-4 w-4" /> Isian
                                </a>
                            @endcan
                        </div>
                    </div>
                </div>

                <div class="grid gap-4 px-5 py-4 md:grid-cols-2">
                    <div>
                        <p class="gov-label">Instruksi / Informasi</p>
                        @if ($d->instruksi)
                            <p class="text-sm leading-relaxed text-slate-700">{{ $d->instruksi }}</p>
                        @else
                            <p class="text-sm italic text-slate-400">Belum diisi — menunggu perintah pimpinan.</p>
                        @endif
                        <p class="mt-2 text-[11px] text-slate-400">
                            Diregister {{ $d->tgl_disposisi?->translatedFormat('d M Y H:i') }} oleh {{ $d->pembuat?->name ?? '-' }}
                        </p>
                    </div>
                    <div>
                        <p class="gov-label">Diteruskan Kepada</p>
                        <div class="space-y-2">
                            @forelse ($d->tujuan as $t)
                                <div class="rounded-lg border border-slate-200 px-3 py-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-semibold text-slate-700">{{ $t->unit?->nama }}</span>
                                        <x-badge :value="$t->status_tindak_lanjut" />
                                    </div>
                                    @can('ubah', $t)
                                        <form method="POST" action="{{ route('tujuan.status', $t) }}" class="mt-2 flex items-center gap-1.5">
                                            @csrf
                                            @method('PATCH')
                                            <label class="sr-only" for="status-{{ $t->id }}">Status tindak lanjut {{ $t->unit?->nama }}</label>
                                            <select id="status-{{ $t->id }}" name="status" class="gov-input !py-1 !text-[11px]">
                                                @foreach (App\Models\DisposisiTujuan::STATUS as $nilai => $label)
                                                    <option value="{{ $nilai }}" @selected($t->status_tindak_lanjut === $nilai)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <button class="gov-btn-outline !px-2.5 !py-1 text-[11px]">Simpan</button>
                                        </form>
                                    @endcan
                                    @if ($t->tgl_selesai)
                                        <p class="mt-1 text-[11px] text-slate-400">
                                            Selesai {{ $t->tgl_selesai->translatedFormat('d M Y') }}{{ $t->penyelesai ? ' · ' . $t->penyelesai->name : '' }}
                                        </p>
                                    @endif
                                    @if ($t->catatan)
                                        <p class="mt-1 text-[11px] text-slate-500">{{ $t->catatan }}</p>
                                    @endif
                                    @if ($t->bukti_path)
                                        <a href="{{ route('tujuan.bukti.unduh', $t) }}" target="_blank"
                                           class="mt-1 inline-flex items-center gap-1 text-[11px] font-semibold text-gov-700 hover:underline">
                                            <x-icon name="document" class="h-3.5 w-3.5" /> {{ $t->bukti_nama }}
                                        </a>
                                    @endif
                                </div>
                            @empty
                                <p class="text-sm italic text-slate-400">Belum diteruskan — menunggu perintah pimpinan.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="gov-card px-6 py-14 text-center">
                <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                    <x-icon name="forward" class="h-6 w-6" />
                </span>
                <p class="mt-3 text-sm font-semibold text-slate-600">Belum ada register</p>
                <p class="mt-1 text-xs text-slate-500">Register dibuat dari antrean di atas atau halaman detail surat masuk.</p>
            </div>
        @endforelse
    </div>

    @if ($items->hasPages())
        <div class="mt-4">{{ $items->links() }}</div>
    @endif
@endsection
