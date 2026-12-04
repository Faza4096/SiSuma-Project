@extends('layouts.sisurat')

@section('judul', 'Arsip Terhapus')
@section('subjudul', 'Surat yang dihapus masih dapat dipulihkan atau dihapus permanen.')

@section('aksi')
    <a href="{{ route('surat-masuk.index') }}" class="gov-btn-outline">
        <x-icon name="mail-in" class="h-4 w-4" /> Surat Masuk
    </a>
@endsection

@section('isi')
    <div class="gov-card overflow-hidden">
        <div class="gov-card-head">
            <p class="gov-card-title">Surat Terhapus</p>
            <p class="text-xs text-slate-500">{{ $surat->total() }} surat</p>
        </div>

        <div class="overflow-x-auto">
            <table class="gov-table-w900 divide-y divide-slate-100">
                <thead class="bg-slate-50/70">
                    <tr>
                        <th class="gov-th w-[144px]">No. Agenda</th>
                        <th class="gov-th">Perihal &amp; Nomor Surat</th>
                        <th class="gov-th w-[176px]">Pengirim</th>
                        <th class="gov-th w-[148px]">Dihapus</th>
                        <th class="gov-th w-[208px] pr-5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($surat as $s)
                        <tr class="hover:bg-slate-50/70">
                            <td class="gov-td whitespace-nowrap font-mono text-xs font-semibold tabular-nums text-gov-800">{{ $s->no_agenda }}</td>
                            <td class="gov-td">
                                <p class="font-semibold text-slate-800">{{ $s->perihal }}</p>
                                <p class="mt-0.5 font-mono text-xs text-slate-500">{{ $s->no_surat }}</p>
                            </td>
                            <td class="gov-td text-xs leading-snug">{{ $s->instansi?->nama ?? '-' }}</td>
                            <td class="gov-td whitespace-nowrap text-xs tabular-nums">
                                {{ $s->deleted_at?->translatedFormat('d M Y') }}
                                <p class="text-slate-400">{{ $s->deleted_at?->translatedFormat('H:i') }}</p>
                            </td>
                            <td class="gov-td">
                                <div class="flex flex-wrap items-center justify-end gap-1">
                                    @can('pulihkan', $s)
                                        <form method="POST" action="{{ route('surat-masuk.pulihkan', $s) }}"
                                              onsubmit="return confirm('Pulihkan surat {{ $s->no_agenda }} ke daftar surat masuk?')">
                                            @csrf @method('PATCH')
                                            <button class="gov-btn-outline !px-2.5 !py-1.5 text-xs">
                                                <x-icon name="check" class="h-4 w-4" /> Pulihkan
                                            </button>
                                        </form>
                                    @endcan
                                    @can('hapusPermanen', $s)
                                        <a href="{{ route('surat-masuk.hapus-permanen.form', $s) }}"
                                           class="gov-btn-danger !px-2.5 !py-1.5 text-xs">
                                            <x-icon name="trash" class="h-4 w-4" /> Hapus Permanen
                                        </a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-14 text-center">
                                <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                                    <x-icon name="trash" class="h-6 w-6" />
                                </span>
                                <p class="mt-3 text-sm font-semibold text-slate-600">Arsip terhapus kosong</p>
                                <p class="mt-1 text-xs text-slate-500">Surat yang dihapus akan muncul di sini.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($surat->hasPages())
            <div class="border-t border-slate-100 px-5 py-3">{{ $surat->links() }}</div>
        @endif
    </div>
@endsection
