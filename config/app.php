<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Laravel'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => 'UTC',

    /*
    |--------------------------------------------------------------------------
    | Business Timezone
    |--------------------------------------------------------------------------
    |
    | Zona waktu operasional bengkel. Seluruh timestamp TETAP disimpan dalam
    | UTC (lihat 'timezone' di atas), dan zona ini hanya dipakai untuk
    | perhitungan yang menyangkut tanggal bisnis, misalnya gate ketersediaan
    | slot dan penentuan "hari ini" pada laporan.
    |
    | PRD fitur deadline § 3.1 dan § 9 menetapkan pemisahan ini agar mobile
    | tidak perlu menebak zona waktu server.
    |
    */
    'business_timezone' => env('BUSINESS_TIMEZONE', 'Asia/Jakarta'),

    /*
     | Jam operasional bengkel (WIB, format H:i:s), sesuai jam buka resmi PMM
     | AutoCare. Slot jadwal tidak boleh dimulai sebelum jam buka atau
     | berakhir setelah jam tutup.
     */
    'jam_buka' => env('BENGKEL_JAM_BUKA', '08:30:00'),

    'jam_tutup' => env('BENGKEL_JAM_TUTUP', '17:30:00'),

    /*
     | Toleransi keterlambatan pelanggan (menit) setelah jam mulai slot, mengikuti
     | bengkel resmi (Honda Autoland: lewat 15 menit dialihkan ke antrean biasa).
     | Setelah lewat, admin boleh menandai "Tidak Datang" atau "Jadikan Walk-in".
     */
    'toleransi_telat_menit' => (int) env('TOLERANSI_TELAT_MENIT', 15),
    'batas_batal_menit' => (int) env('BATAS_BATAL_MENIT', 120),
    'batas_ambil_hari' => 3,
    'denda_inap_per_hari' => (int) env('DENDA_INAP_PER_HARI', 50000),
    'garansi_hari' => 14,

    /*
     | Verifikasi OTP lewat email (lihat .docs/PRD_VERIFIKASI_OTP_EMAIL.md).
     |
     | Fitur dibalik flag OTP_AKTIF supaya aplikasi mobile lama tetap berjalan
     | (register masih mengembalikan token, email profil langsung disimpan)
     | sampai versi aplikasi baru siap. Batas kirim dihitung dari baris
     | tb_otp_email, jadi hanya pengiriman yang benar-benar terjadi yang
     | dihitung; percobaan gagal tidak memblokir pelanggan.
     */
    'otp_aktif' => (bool) env('OTP_AKTIF', false),
    'otp_panjang' => 6,
    'otp_kedaluwarsa_menit' => 10,
    'otp_maks_percobaan' => 5,
    'otp_jeda_detik' => 60,
    'otp_maks_per_jam' => 5,
    'otp_maks_per_jam_per_ip' => 3,
    'otp_jeda_daftar_per_ip_menit' => 10,
    'otp_batas_kirim_harian' => 400,
    'otp_maks_per_hari_per_user' => 3,

    /*
     | Template slot harian untuk jadwal otomatis (command slot:buat-otomatis).
     |
     | Jam tiap slot TIDAK lagi ditulis manual: sistem membagi rentang
     | jam_buka s.d. jam_tutup menjadi `template_slot_harian` slot, masing-masing
     | berdurasi `template_slot_durasi` menit, berurutan mulai jam buka.
     | Slot terakhir dipangkas tepat di jam tutup.
     |
     | Contoh bawaan (08:30–17:30, 5 slot × 120 menit):
     |   08:30–10:30, 10:30–12:30, 12:30–14:30, 14:30–16:30, 16:30–17:30
     |
     | Kuota tiap slot mengikuti jumlah mekanik aktif saat slot dibuat.
     */
    'template_slot_harian' => (int) env('TEMPLATE_JADWAL_HARIAN', 5),

    'template_slot_durasi' => (int) env('TEMPLATE_DURASI_MENIT', 120),

    /*
     | Persetujuan pelanggan untuk item tambahan: pengingat lalu batas jawab.
     | Saat dikerjakan `persetujuan_batas_menit`, estimasi awal `persetujuan_estimasi_menit`.
     | Bawaan ditolak supaya pelanggan tidak pernah ditagih tanpa izin.
     */
    'persetujuan_batas_menit' => (int) env('PERSETUJUAN_BATAS_MENIT', 120),

    'persetujuan_pengingat_menit' => (int) env('PERSETUJUAN_PENGINGAT_MENIT', 60),

    'persetujuan_estimasi_menit' => (int) env('PERSETUJUAN_ESTIMASI_MENIT', 1440),

    'persetujuan_estimasi_pengingat_menit' => (int) env('PERSETUJUAN_ESTIMASI_PENGINGAT_MENIT', 1260),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'id'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache", "array"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
