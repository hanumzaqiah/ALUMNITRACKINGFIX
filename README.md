Informasi Login

Gunakan akun berikut untuk mengakses sistem dari website:

Username: admin
Password: admin123

Pengujian Fitur Sistem Alumni Tracker
| No | Halaman     | Fitur                   | Deskripsi Pengujian                                 | Hasil yang Diharapkan                  | Status                                  |
| -- | ----------- | ----------------------- | --------------------------------------------------- | -------------------------------------- | --------------------------------------- |
| 1  | Login       | Login User              | Input username & password                           | Berhasil masuk ke dashboard            | ✅ Berhasil                              |
| 2  | Data Alumni | Import CSV              | Upload file CSV alumni                              | Data berhasil masuk ke sistem          | ✅ Berhasil                              |
| 3  | Data Alumni | Lacak Data              | Melacak data berdasarkan input (nama/NIM/dll)       | Data yang dicari muncul                | ⚠️ Sebagian (search nama belum optimal) |
| 4  | Data Alumni | Perbaiki Data           | Memperbaiki data input salah/kosong                 | Field kosong akan  terisi dari data    | ✅ Berhasil                              |
| 5  | Data Alumni | Verifikasi PDDikti      | Generate data ke halaman verifikasi                 | Data tampil untuk diverifikasi         | ✅ Berhasil                              |
| 6  | Data Alumni | Tambah Manual           | Input data alumni manual                            | Data berhasil ditambahkan              | ✅ Berhasil                              |
| 7  | Data Alumni | Export CSV              | Export data alumni                                  | File CSV berhasil diunduh              | ✅ Berhasil                              |
| 8  | Data Alumni | Template CSV            | Download template CSV                               | Template bisa digunakan untuk import   | ✅ Berhasil                              |
| 9  | Data Alumni | Hapus Semua             | Hapus seluruh data alumni                           | Semua data terhapus                    | ✅ Berhasil                              |
| 10 | Verifikasi  | Import CSV Verifikasi   | Upload data untuk verifikasi                        | Data masuk ke halaman verifikasi       | ✅ Berhasil                              |
| 11 | Verifikasi  | Track Data              | Melacak data ke PDDikti                             | Data bisa diverifikasi ulang           | ✅ Berhasil                              |
| 12 | Verifikasi  | Hapus Semua Data        | Menghapus semua data verifikasi                     | Data verifikasi kosong                 | ✅ Berhasil                              |
| 13 | Verifikasi  | Export Hasil            | Export hasil verifikasi                             | File Excel berhasil diunduh            | ✅ Berhasil                              |
| 14 | Verifikasi  | Simpan Verifikasi       | Simpan hasil verifikasi                             | Data tersimpan                         | ✅ Berhasil                              |
| 15 | Verifikasi  | Edit Data               | Edit kolom tertentu (posisi, catatan, tempat kerja) | Perubahan tersimpan                    | ✅ Berhasil                              |
| 16 | Verifikasi  | Centang Terverifikasi   | Status verifikasi otomatis                          | Tidak bisa centang manual              | ✅ Sesuai                                |
| 17 | Kelengkapan | Monitoring Completeness | Menampilkan kelengkapan data per fakultas           | Persentase tampil benar                | ✅ Berhasil                              |
| 18 | Laporan     | Generate Laporan        | Menampilkan skor akhir                              | Skor tampil sesuai (100%)              | ✅ Berhasil                              |
| 19 | Laporan     | Export PDF              | Cetak laporan                                       | File PDF berhasil dibuat               | ✅ Berhasil                              |
| 20 | Global      | Search Data             | Pencarian berdasarkan nama saja                     | Data muncul sesuai nama                | ❌ Bermasalah                            |

Catatan Bug / Kendala
| No | Fitur  | Masalah                | Keterangan                                                 |
| -- | ------ | ---------------------- | ---------------------------------------------------------- |
| 1  | Search | Tidak optimal          | Pencarian hanya nama tidak bekerja, harus kombinasi filter |
| 2  | Search | Filter tidak fleksibel | Harus isi fakultas/tahun/status agar hasil muncul          |


⚙️ Catatan Pengembangan
Sistem menggunakan PHP Native (tanpa framework) sehingga ringan dan mudah dikembangkan
Database di-import melalui file:
db_alumni.sql
Integrasi data menggunakan:
Import CSV
Generate otomatis field kosong
Verifikasi data terhubung dengan:
PDDikti (melalui link eksternal)


💡 Catatan Tambahan
Sistem dirancang untuk mengelola 142.293 data alumni
Menggunakan metode penilaian:
Coverage (40%)
Accuracy (40%)
Completeness (20%)
Fokus utama:
Tracking data alumni
Verifikasi data
Evaluasi kualitas data


