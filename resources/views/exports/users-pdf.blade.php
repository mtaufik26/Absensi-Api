<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Daftar Pengguna</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #333; padding: 6px; text-align: left; }
        th { background-color: #f5f5f5; }
        h2 { text-align: center; margin-bottom: 20px; }
    </style>
</head>
<body>
    <h2>Daftar Pengguna Sistem Absensi</h2>
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Nama</th>
                <th>Email</th>
                <th>NIP</th>
                <th>Role</th>
                <th>No HP</th>
                <th>Jenis Kelamin</th>
                <th>Tgl Lahir</th>
                <th>Status</th>
                <th>Jumlah Absen</th>
            </tr>
        </thead>
        <tbody>
            @foreach($users as $index => $u)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $u->nama }}</td>
                    <td>{{ $u->email }}</td>
                    <td>{{ $u->nip ?? '-' }}</td>
                    <td>{{ ucfirst($u->role) }}</td>
                    <td>{{ $u->nomor_hp ?? '-' }}</td>
                    <td>{{ $u->jenis_kelamin ?? '-' }}</td>
                    <td>{{ $u->tanggal_lahir ? $u->tanggal_lahir->format('d-m-Y') : '-' }}</td>
                    <td>{{ $u->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                    <td>{{ $u->absensis_count }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
