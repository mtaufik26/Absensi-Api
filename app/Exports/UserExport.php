<?php

namespace App\Exports;

use App\Models\User;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class UserExport implements FromCollection, WithHeadings, WithMapping
{
    protected $filters;

    public function __construct(array $filters = [])
    {
        $this->filters = $filters;
    }

    public function collection()
    {
        $query = User::query();

        if (!empty($this->filters['search'])) {
            $search = $this->filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'LIKE', "%$search%")
                  ->orWhere('email', 'LIKE', "%$search%")
                  ->orWhere('nip', 'LIKE', "%$search%");
            });
        }

        if (!empty($this->filters['role'])) {
            $query->where('role', $this->filters['role']);
        }

        if (isset($this->filters['is_active'])) {
            $isActive = $this->filters['is_active'] === 'true' || $this->filters['is_active'] === '1';
            $query->where('is_active', $isActive);
        }

        if (!empty($this->filters['jenis_kelamin'])) {
            $query->where('jenis_kelamin', $this->filters['jenis_kelamin']);
        }

        if (!empty($this->filters['tanggal_awal']) && !empty($this->filters['tanggal_akhir'])) {
            $awal = \Carbon\Carbon::parse($this->filters['tanggal_awal'])->startOfDay();
            $akhir = \Carbon\Carbon::parse($this->filters['tanggal_akhir'])->endOfDay();
            $query->whereBetween('tanggal_lahir', [$awal, $akhir]);
        }

        return $query->withCount('absensis')->get();
    }

    public function headings(): array
    {
        return [
            'No',
            'Nama',
            'Email',
            'NIP',
            'Role',
            'No HP',
            'Jenis Kelamin',
            'Tanggal Lahir',
            'Status Aktif',
            'Jumlah Absen',
        ];
    }

    public function map($user): array
    {
        static $no = 0;
        $no++;

        return [
            $no,
            $user->nama,
            $user->email,
            $user->nip ?? '-',
            ucfirst($user->role),
            $user->nomor_hp ?? '-',
            $user->jenis_kelamin ?? '-',
            $user->tanggal_lahir ? $user->tanggal_lahir->format('d-m-Y') : '-',
            $user->is_active ? 'Aktif' : 'Nonaktif',
            $user->absensis_count,
        ];
    }
}
