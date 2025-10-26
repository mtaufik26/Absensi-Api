<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Laporan Absensi</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #333; padding: 6px; text-align: left; }
        th { background-color: #f5f5f5; }
        h2 { text-align: center; }
    </style>
</head>
<body>
    <h2>Laporan Absensi</h2>
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Nama Pegawai</th>
                <th>NIP</th>
                <th>Email</th>
                <th>Status</th>
                <th>Status Absen</th>
                <th>Waktu Masuk</th>
                <th>Waktu Keluar</th>
                <th>Durasi Kerja</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($absensi as $index => $a)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $a->user->nama ?? '-' }}</td>
                    <td>{{ $a->user->nip ?? '-' }}</td>
                    <td>{{ $a->user->email ?? '-' }}</td>
                    <td>{{ ucfirst($a->status ?? '-') }}</td>
                    <td>{{ ucfirst($a->status_absen ?? '-') }}</td>
                    <td>{{ $a->waktu_masuk ? $a->waktu_masuk->format('d-m-Y H:i') : '-' }}</td>
                    <td>{{ $a->waktu_keluar ? $a->waktu_keluar->format('d-m-Y H:i') : '-' }}</td>
                    <td>{{ $a->durasi_kerja }}</td>
                    <td>{{ $a->keterangan ?? '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
