@extends('layouts.sisurat')

@php
    $subjudul = match (true) {
        $usul->sudahDimusnahkan() => 'Arsip sudah dimusnahkan; tanggal dan petugasnya tercatat.',
        $usul->sudahDitetapkan() => 'Berita acara sudah diterbitkan dan siap dicetak.',
        default => 'Periksa daftar arsip, lalu tetapkan untuk menerbitkan berita acara.',
    };
@endphp

@section('judul', 'Usul Musnah ' . $usul->nomor)
@section('subjudul', $subjudul)

@section('aksi')
    <a href="{{ route('retensi.index') }}" class="gov-btn-outline">Kembali</a>

    @if ($usul->sudahDitetapkan())
        <a href="{{ route('retensi.berita-acara', $usul) }}" target="_blank" class="gov-btn-outline">
            <x-icon name="print" class="h-4 w-4" /> Berita Acara
        </a>
        <a href="{{ route('retensi.berita-acara.pdf', $usul) }}" class="gov-btn">
            <x-icon name="download" class="h-4 w-4" /> Unduh PDF
        </a>
    @else
        <form method="POST" action="{{ route('retensi.tetapkan', $usul) }}"
              onsubmit="return confirm('Tetapkan usul dan terbitkan berita acara? Setelah ditetapkan usul tidak dapat diubah.')">
            @csrf @method('PATCH')
            <button class="gov-btn"><x-icon name="check" class="h-4 w-4" /> Tetapkan &amp; Terbitkan Berita Acara</button>
        </form>
    @endif
@endsection

@section('isi')
    <div class="gov-card mb-4">
        <div class="gov-card-head">
            <div>
                <p class="gov-card-title">{{ $usul->nomor }}</p>
                <p class="text-xs text-slate-500">Dibuat {{ $usul->tanggal?->translatedFormat('d F Y') }} oleh {{ $usul->pembuat?->name ?? '-' }}</p>
            </div>
            <x-badge :value="$usul->status" />
        </div>

        <dl class="grid gap-x-8 gap-y-4 p-5 sm:grid-cols-3">
            <div>
                <dt class="gov-label">Jumlah Arsip</dt>
                <dd class="text-sm font-semibold text-slate-700">{{ $usul->item->count() }} berkas</dd>
            </div>
            <div>
                <dt class="gov-label">Berita Acara</dt>
                <dd class="font-mono text-sm text-slate-700">{{ $usul->berita_acara_nomor ?? 'Belum diterbitkan' }}</dd>
            </div>
            <div>
                <dt class="gov-label">Ditetapkan</dt>
                <dd class="text-sm text-slate-700">
                    @if ($usul->ditetapkan_pada)
                        {{ $usul->ditetapkan_pada->translatedFormat('d F Y H:i') }}
                        @if ($usul->penetap) · {{ $usul->penetap->name }} @endif
                    @else
                        -
                    @endif
                </dd>
            </div>
            @if ($usul->keterangan)
                <div class="sm:col-span-3">
                    <dt class="gov-label">Keterangan</dt>
                    <dd class="text-sm text-slate-700">{{ $usul->keterangan }}</dd>
                </div>
            @endif
        </dl>
    </div>

    <div class="gov-card overflow-hidden">
        <div class="gov-card-head">
            <p class="gov-card-title">Daftar Arsip</p>
            <p class="text-xs text-slate-500">{{ $usul->item->count() }} arsip dimusnahkan</p>
        </div>

        <div class="overflow-x-auto">
            <table class="gov-table-w980 divide-y divide-slate-100">
                <thead class="bg-slate-50/70">
                    <tr>
                        <th class="gov-th w-[44px]">No</th>
                        <th class="gov-th w-[140px]">No. Agenda</th>
                        <th class="gov-th">Perihal</th>
                        <th class="gov-th w-[150px]">No. Surat</th>
                        <th class="gov-th w-[140px]">Retensi</th>
                        <th class="gov-th w-[110px]">Berakhir</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($usul->item as $i => $item)
                        <tr>
                            <td class="gov-td text-xs tabular-nums text-slate-500">{{ $i + 1 }}</td>
                            <td class="gov-td whitespace-nowrap font-mono text-xs font-semibold text-gov-800">{{ $item->no_agenda }}</td>
                            <td class="gov-td text-sm text-slate-700">{{ $item->perihal }}</td>
                            <td class="gov-td font-mono text-xs text-slate-600">{{ $item->no_surat }}</td>
                            <td class="gov-td text-xs">{{ $item->retensiLabel() }}</td>
                            <td class="gov-td whitespace-nowrap text-xs tabular-nums">{{ $item->retensi_sampai?->translatedFormat('d M Y') ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-12 text-center text-sm text-slate-500">
                                Usul ini belum memiliki arsip.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @unless ($usul->sudahDitetapkan())
            <div class="flex justify-end border-t border-slate-100 p-5">
                <form method="POST" action="{{ route('retensi.destroy', $usul) }}"
                      onsubmit="return confirm('Hapus usul musnah {{ $usul->nomor }}?')">
                    @csrf @method('DELETE')
                    <button class="gov-btn-danger"><x-icon name="trash" class="h-4 w-4" /> Hapus Usul</button>
                </form>
            </div>
        @endunless
    </div>

    @if ($usul->sudahDimusnahkan())
        <div class="gov-card mt-4 p-5">
            <p class="gov-card-title">Pemusnahan Tercatat</p>
            <p class="mt-2 text-sm text-slate-600">
                Arsip dimusnahkan pada
                <span class="font-semibold">{{ $usul->dimusnahkan_pada?->translatedFormat('d F Y') ?? '-' }}</span>
                oleh <span class="font-semibold">{{ $usul->pemusnah?->name ?? '-' }}</span>.
            </p>
            <p class="mt-1 text-xs text-slate-500">
                Surat terkait kini berstatus <strong>Dimusnahkan</strong> dan tidak lagi muncul di daftar Diarsipkan.
            </p>
        </div>
    @elseif ($usul->sudahDitetapkan())
        <div class="gov-card mt-4">
            <div class="gov-card-head">
                <div>
                    <p class="gov-card-title">Tandai Sudah Dimusnahkan</p>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Catat pelaksanaan pemusnahan berkas fisik setelah berita acara ditandatangani.
                    </p>
                </div>
            </div>
            <form method="POST" action="{{ route('retensi.musnahkan', $usul) }}"
                  class="grid gap-3 p-5 md:grid-cols-[12rem_1fr_auto]"
                  onsubmit="return confirm('Tandai arsip pada usul ini sudah dimusnahkan? Status surat akan berubah menjadi Dimusnahkan.')">
                @csrf @method('PATCH')
                <div>
                    <label class="gov-label" for="tanggal_musnah">Tanggal Pemusnahan</label>
                    <input type="date" id="tanggal_musnah" name="tanggal" required
                           max="{{ now()->toDateString() }}"
                           value="{{ old('tanggal', now()->toDateString()) }}" class="gov-input">
                </div>
                <div>
                    <label class="gov-label" for="petugas_id">Petugas</label>
                    <select id="petugas_id" name="petugas_id" required class="gov-input">
                        @foreach ($petugas as $p)
                            <option value="{{ $p->id }}" @selected((int) old('petugas_id', auth()->id()) === $p->id)>{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-end">
                    <button class="gov-btn"><x-icon name="check" class="h-4 w-4" /> Tandai Dimusnahkan</button>
                </div>
            </form>
        </div>
    @endif
@endsection
