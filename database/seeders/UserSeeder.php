<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // 🧑‍💼 2 Admin
        User::create([
            'nama' => 'Admin Utama',
            'email' => 'admin1@example.com',
            'password' => Hash::make('admin123'),
            'role' => 'admin',
            'is_active' => true,
            'foto' => null,
        ]);

        User::create([
            'nama' => 'Admin Kedua',
            'email' => 'admin2@example.com',
            'password' => Hash::make('admin123'),
            'role' => 'admin',
            'is_active' => true,
            'foto' => null,
        ]);

        // 👨‍🔧 4 Pegawai
        User::create([
            'nama' => 'Ahmad Taufik',
            'email' => 'taufik@example.com',
            'password' => Hash::make('pegawai123'),
            'role' => 'pegawai',
            'nip' => '0806001001',
            'nomor_hp' => '081234567890',
            'alamat' => 'Jl. Merpati No.1',
            'tanggal_lahir' => '2000-06-08',
            'jenis_kelamin' => 'laki-laki',
            'device_id' => 'device-001',
            'is_active' => true,
        ]);

        User::create([
            'nama' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => Hash::make('pegawai123'),
            'role' => 'pegawai',
            'nip' => '1207002002',
            'nomor_hp' => '081234567891',
            'alamat' => 'Jl. Kenanga No.2',
            'tanggal_lahir' => '2001-07-12',
            'jenis_kelamin' => 'laki-laki',
            'device_id' => 'device-002',
            'is_active' => true,
        ]);
    }
}
