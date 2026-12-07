# Menjalankan HRIS di komputer sendiri dan membuat login pertama

Repo ini **tidak berisi database, user atau password**. Setiap komputer membuat database kosong, kunci enkripsi dan admin pertamanya sendiri. Langkah di bawah sudah diuji dari repo ini pada 07-12-2026.

## 1. Yang dibutuhkan

- PHP 8.3 dengan ekstensi: openssl, pdo_mysql, mbstring, intl, zip, gd, sodium, fileinfo
- Composer
- MariaDB 10.11+ (atau MySQL 8)
- Node.js 20+
- Kedua repo diletakkan **berdampingan** dengan nama folder seperti ini:

```
<folder kerja>\
  hris-backend\         (repo ini)
  hris-web-frontend\    (repo tampilan)
```

## 2. Database kosong

Jalankan di MariaDB sebagai root. Ganti `<password-db>` dengan password Anda sendiri.

```sql
CREATE DATABASE hris CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'hris_app'@'127.0.0.1' IDENTIFIED BY '<password-db>';
GRANT ALL ON hris.* TO 'hris_app'@'127.0.0.1';
```

## 3. Backend: env, tabel, admin pertama

Jalankan di folder `hris-backend`:

```powershell
composer install
php scripts/make-env.php
```

- `make-env.php` membuat file **`hris-backend\.env.hrislocal`**, yaitu env backend, lengkap dengan kunci acak yang baru.
- Buka file itu, lalu isi bagian database: `HRIS_DB_PORT`, `HRIS_DB_PASSWORD` dan `HRIS_OWNER_PASSWORD`. Isi password dengan `<password-db>` dari langkah 2.
- **Jangan buat file `.env` biasa.** HRIS membaca `.env.hrislocal`.
- Simpan salinan `.env.hrislocal` di tempat aman. Tanpa kunci di dalamnya, data gaji dan data identitas tidak bisa dibuka lagi.
- Jangan pernah commit file `.env.hrislocal`.

Lalu buat tabel dan admin pertama:

```powershell
$env:APP_ENV='hrislocal'
php artisan hris:migrate
php artisan hris:first-admin admin "Admin HRIS" --file=C:\temp\password-awal.txt
```

- Password sekali pakai **hanya ditulis ke file** `C:\temp\password-awal.txt`, tidak muncul di layar.
- Saat login pertama, password wajib diganti. Setelah itu hapus file tersebut.

## 4. Tampilan (frontend)

Jalankan di folder `hris-web-frontend`:

```powershell
node scripts/build-hris-server.mjs
$env:HRIS_PHP='C:\php\php.exe'   # lokasi php.exe di komputer Anda
node scripts/serve-hris.mjs
```

- Buka **http://127.0.0.1:3200**.
- Login dengan User ID `admin` dan password dari file `password-awal.txt`, lalu ganti password.
- Kalau port 3200 sudah dipakai, jalankan `$env:HRIS_PORT='3400'` sebelum `serve-hris.mjs`, lalu buka port itu. `HRIS_ORIGIN` dan `APP_URL` di `.env.hrislocal` tidak perlu diubah.

## 5. Kalau tidak bisa login

| Pesan | Penyebab dan solusi |
|---|---|
| "The HRIS API does not answer" | Server PHP belum siap. Tunggu beberapa detik lalu muat ulang. Kalau tetap muncul, cek `HRIS_PHP` dan `hris-backend\storage\logs`. |
| "The user ID or password is wrong" | Password salah. Buat password baru: `php artisan hris:first-admin` dengan user ID lain, atau minta admin lain mereset. |
| "A general .env file was found" | Hapus file `.env` di `hris-backend`, karena yang dipakai `.env.hrislocal`. |
| "The settings file .env.hrislocal is missing" | Langkah 3 belum dijalankan, atau folder backend tidak bernama `hris-backend` atau tidak berdampingan dengan frontend. |
| Akun terkunci setelah salah berkali-kali | Tunggu 15 menit, atau buka kuncinya lewat User Manager oleh admin lain. |

## 6. Data

- Setelah langkah di atas, database masih **kosong**: belum ada master, karyawan maupun gaji. Master dan setup diisi lewat layar, atau diimpor dari paket data dummy terpisah.
- Data dummy **tidak** disimpan di repo ini.
- **Jangan pernah memakai data karyawan asli** untuk uji di komputer pengembang.
