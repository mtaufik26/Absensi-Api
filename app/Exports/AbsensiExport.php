<?php

namespace App\Exports;

use App\Models\Absensi;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class AbsensiExport implements FromCollection, WithHeadings, WithMapping
{
    protected $filters;

    public function __construct(array $filters = [])
    {
        $this->filters = $filters;
    }

    public function collection()
    {
        $query = Absensi::with('user');

        // Terapkan filter seperti di method index()
        if (!empty($this->filters['search'])) {
            $search = $this->filters['search'];
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('nama', 'like', "%$search%")
                  ->orWhere('email', 'like', "%$search%")
                  ->orWhere('nip', 'like', "%$search%");
            });
        }

        if (!empty($this->filters['status_absen'])) {
            $query->where('status_absen', $this->filters['status_absen']);
        }

        if (!empty($this->filters['status'])) {
            $query->where('status', $this->filters['status']);
        }

        if (!empty($this->filters['tanggal'])) {
            $query->whereDate('waktu_masuk', $this->filters['tanggal']);
        }

        if (!empty($this->filters['tanggal_awal']) && !empty($this->filters['tanggal_akhir'])) {
            $query->whereBetween('waktu_masuk', [$this->filters['tanggal_awal'], $this->filters['tanggal_akhir']]);
        }

        $absensi = $query->orderBy('waktu_masuk', 'desc')->get();

        return $absensi->map(function ($absen) {
            if ($absen->waktu_masuk && $absen->waktu_keluar) {
                $masuk = Carbon::parse($absen->waktu_masuk);
                $keluar = Carbon::parse($absen->waktu_keluar);
                $absen->durasi_kerja = $keluar->diff($masuk)->format('%h jam %i menit');
            } else {
                $absen->durasi_kerja = '-';
            }
            return $absen;
        });
    }

    public function headings(): array
    {
        return [
            'No',
            'Nama Pegawai',
            'NIP',
            'Email',
            'Status',
            'Status Absen',
            'Waktu Masuk',
            'Waktu Keluar',
            'Durasi Kerja',
            'Keterangan',
            'Latitude',
            'Longitude',
        ];
    }

    public function map($absen): array
    {
        static $no = 0;
        $no++;

        return [
            $no,
            $absen->user->nama ?? '-',
            $absen->user->nip ?? '-',
            $absen->user->email ?? '-',
            ucfirst($absen->status ?? '-'),
            ucfirst($absen->status_absen ?? '-'),
            $absen->waktu_masuk ? $absen->waktu_masuk->format('d-m-Y H:i') : '-',
            $absen->waktu_keluar ? $absen->waktu_keluar->format('d-m-Y H:i') : '-',
            $absen->durasi_kerja,
            $absen->keterangan ?? '-',
            $absen->latitude ?? '-',
            $absen->longitude ?? '-',
        ];
    }
}
