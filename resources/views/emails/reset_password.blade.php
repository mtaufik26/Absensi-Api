<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password</title>
</head>
<body style="margin: 0; background-color: #f5f7fa; font-family: Arial, sans-serif; color: #333333; line-height: 1.6;">
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 5px 15px rgba(0,0,0,0.08);">
        <tr>
            <td style="background-color: #2575fc; padding: 30px 20px; text-align: center;">
                <h1 style="color: white; font-size: 28px; font-weight: 600; margin: 0;">Reset Password</h1>
                <p style="color: white; margin-top: 10px;">Permintaan Reset Password Anda</p>
            </td>
        </tr>
        <tr>
            <td style="padding: 40px 30px;">
                <div style="color: #333333; font-size: 14px; margin-bottom: 20px;">
                    <p>Halo,</p>
                    <p>Kami menerima permintaan untuk mereset password akun Anda. Gunakan kode OTP berikut untuk melanjutkan proses reset password:</p>
                </div>

                <div style="background-color: #f0f2f5; border: 2px dashed #cccccc; border-radius: 8px; padding: 20px; text-align: center; margin: 25px 0; font-size: 32px; font-weight: bold; letter-spacing: 6px; color: #111111; font-family: monospace;">
                    {{ $token }}
                </div>

                <div style="background-color: #e8f4fd; border-left: 4px solid #2575fc; padding: 15px; margin: 20px 0; border-radius: 0 8px 8px 0;">
                    <h3 style="color: #2575fc; margin: 0 0 10px 0; font-size: 18px;">Petunjuk Penggunaan:</h3>
                    <ul style="padding-left: 20px; margin: 0; color: #333333;">
                        <li>Salin kode OTP di atas</li>
                        <li>Tempelkan kode pada form reset password</li>
                        <li>Buat password baru yang kuat untuk akun Anda</li>
                    </ul>
                </div>
                <div style="color: #333333; font-size: 14px; margin-top: 20px;">
                    <p>Kode ini berlaku selama <strong>5 menit</strong>. Jika Anda tidak meminta reset password, abaikan email ini.</p>

                    <p>Terima kasih,<br>Tim Support</p>
                </div>
            </td>
        </tr>
        <tr>
            <td style="text-align: center; background-color: #f9fafb; color: #6b7280; font-size: 12px; padding: 20px; border-top: 1px solid #e5e7eb;">
                &copy; {{ date('Y') }} <strong>AbsensiApp</strong> — All rights reserved.
            </td>
        </tr>
    </table>
</body>
</html>
