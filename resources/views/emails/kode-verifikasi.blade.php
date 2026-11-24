<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kode Verifikasi PMM AutoCare</title>
</head>
<body style="margin:0;padding:24px;background:#f5f6f8;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                   style="max-width:480px;background:#ffffff;border-radius:12px;padding:32px;">
                <tr>
                    <td>
                        <h1 style="margin:0 0 8px;font-size:20px;">Kode Verifikasi PMM AutoCare</h1>
                        <p style="margin:0 0 24px;font-size:14px;color:#4b5563;">
                            @if ($nama)
                                Halo {{ $nama }},
                            @else
                                Halo,
                            @endif
                            pakai kode ini untuk {{ $keperluanTeks }}.
                        </p>
                        <p style="margin:0 0 24px;font-size:36px;font-weight:bold;letter-spacing:8px;text-align:center;">
                            {{ $kode }}
                        </p>
                        <p style="margin:0 0 8px;font-size:14px;color:#4b5563;">
                            Kode berlaku {{ $kedaluwarsaMenit }} menit sejak email ini dikirim.
                        </p>
                        <p style="margin:0;font-size:13px;color:#b91c1c;">
                            Jangan bagikan kode ini kepada siapa pun, termasuk yang mengaku petugas PMM AutoCare.
                        </p>
                    </td>
                </tr>
            </table>
            <p style="margin:16px 0 0;font-size:12px;color:#9ca3af;">
                Abaikan email ini bila Anda tidak meminta kode verifikasi.
            </p>
        </td>
    </tr>
</table>
</body>
</html>
