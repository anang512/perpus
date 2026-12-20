# PerpusKU di Vercel

## 1. Siapkan database MySQL (wajib, Vercel tidak menyediakan MySQL)
Pakai layanan gratis, mis. **TiDB Cloud Serverless** (https://tidbcloud.com) atau Aiven for MySQL.
1. Buat cluster -> catat Host, Port, User, Password, nama database.
2. Buka SQL Editor / klien MySQL, pilih database, lalu jalankan seluruh isi `schema.sql` (sekali saja).

## 2. Environment Variables (Vercel -> Project -> Settings -> Environment Variables)
| Nama     | Isi                                              |
|----------|--------------------------------------------------|
| DB_HOST  | host dari penyedia database                      |
| DB_PORT  | port (TiDB: 4000, umumnya MySQL: 3306)           |
| DB_USER  | user database                                    |
| DB_PASS  | password database                                |
| DB_NAME  | nama database                                    |
| DB_SSL   | `1` (wajib untuk TiDB / Aiven)                   |

## 3. Deploy
- Cara mudah: push folder ini ke GitHub -> "Add New Project" di vercel.com -> pilih repo -> Framework Preset: **Other** -> Deploy.
- Atau CLI: `npm i -g vercel` lalu `vercel --prod` di folder ini.

## 4. Login pertama
Email: `dandiriku@wiskelangan.com` (akun master dari schema.sql). Password awal diberikan terpisah.
**Segera ganti di menu Profil.**

## Catatan
- Foto profil & banner disimpan di database (maks. 3 MB) karena Vercel tidak punya disk permanen.
- Sesi login disimpan di tabel `php_sessions`.
- Lupa password: Master memakai tombol kunci (Reset Password) di menu Kelola Akun untuk membuat password sementara.
