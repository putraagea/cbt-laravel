<?php

namespace Database\Seeders;

use App\Models\Exam;
use App\Models\Question;
use App\Models\User;
use App\Services\ExamCacheService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'Administrator CBT',
                'email' => 'admin@cbt.local',
                'password' => Hash::make('admin123'),
                'role' => User::ROLE_ADMIN,
                'classroom' => null,
                'is_active' => true,
            ]
        );

        User::query()->updateOrCreate(
            ['username' => 'pengawas'],
            [
                'name' => 'Pengawas Ruang 1',
                'email' => 'pengawas@cbt.local',
                'password' => Hash::make('pengawas123'),
                'role' => User::ROLE_PROCTOR,
                'classroom' => null,
                'is_active' => true,
            ]
        );

        $students = [
            ['username' => '2026001', 'name' => 'Budi Santoso', 'classroom' => 'XII-IPA-1'],
            ['username' => '2026002', 'name' => 'Siti Aminah', 'classroom' => 'XII-IPA-1'],
            ['username' => '2026003', 'name' => 'Rizky Pratama', 'classroom' => 'XII-IPA-2'],
            ['username' => '2026004', 'name' => 'Nadia Putri', 'classroom' => 'XII-IPS-1'],
            ['username' => '2026005', 'name' => 'Dimas Nugroho', 'classroom' => 'XII-IPS-2'],
        ];

        $studentPass = Hash::make('siswa123');
        foreach ($students as $s) {
            User::query()->updateOrCreate(
                ['username' => $s['username']],
                [
                    'name' => $s['name'],
                    'password' => $studentPass,
                    'role' => User::ROLE_STUDENT,
                    'classroom' => $s['classroom'],
                    'is_active' => true,
                ]
            );
        }

        $exam = Exam::query()->updateOrCreate(
            ['title' => 'Penilaian Akhir Semester — Informatika'],
            [
                'subject' => 'Informatika',
                'description' => 'Ujian berbasis komputer mencakup basis data, jaringan, pemrograman, dan keamanan siber.',
                'token' => 'CBT202',
                'duration_minutes' => 60,
                'starts_at' => now()->subHours(2),
                'ends_at' => now()->addDays(14),
                'is_published' => true,
                'shuffle_questions' => true,
                'shuffle_options' => true,
                'show_result' => true,
                'max_violations' => 3,
                'passing_score' => 75.00,
            ]
        );

        if ($exam->questions()->count() === 0) {
            $items = [
                [
                    'type' => 'mcq',
                    'body' => 'Komponen apa yang paling efektif digunakan bersama Laravel dan MySQL untuk mengurangi beban baca paket soal saat 1.000 peserta memulai ujian secara bersamaan?',
                    'options' => [
                        ['key' => 'A', 'text' => 'Menyimpan soal di file log'],
                        ['key' => 'B', 'text' => 'Cache in-memory seperti Redis'],
                        ['key' => 'C', 'text' => 'Mengirim email ke setiap peserta'],
                        ['key' => 'D', 'text' => 'Menjalankan backup database tiap detik'],
                        ['key' => 'E', 'text' => 'Mematikan indeks tabel MySQL'],
                    ],
                    'correct_option' => 'B',
                    'points' => 8,
                ],
                [
                    'type' => 'mcq',
                    'body' => 'Constraint basis data manakah yang mencegah 1 peserta membuat dua sesi ujian ganda meskipun menekan tombol "Mulai" berkali-kali?',
                    'options' => [
                        ['key' => 'A', 'text' => 'FULLTEXT INDEX'],
                        ['key' => 'B', 'text' => 'CHECK NULL'],
                        ['key' => 'C', 'text' => 'UNIQUE (exam_id, user_id)'],
                        ['key' => 'D', 'text' => 'ORDER BY id DESC'],
                        ['key' => 'E', 'text' => 'DEFAULT CURRENT_TIMESTAMP'],
                    ],
                    'correct_option' => 'C',
                    'points' => 8,
                ],
                [
                    'type' => 'mcq',
                    'body' => 'Mengapa sisa waktu ujian (timer) wajib divalidasi di sisi server dan tidak boleh hanya mengandalkan jam perangkat peserta?',
                    'options' => [
                        ['key' => 'A', 'text' => 'Agar browser menjadi lebih berat'],
                        ['key' => 'B', 'text' => 'Karena jam perangkat peserta bisa diubah secara manual'],
                        ['key' => 'C', 'text' => 'Karena JavaScript tidak bisa menghitung mundur'],
                        ['key' => 'D', 'text' => 'Supaya soal tidak bisa dibaca offline'],
                        ['key' => 'E', 'text' => 'Agar tampilan warna berubah'],
                    ],
                    'correct_option' => 'B',
                    'points' => 8,
                ],
                [
                    'type' => 'mcq',
                    'body' => 'Operasi SQL apakah yang paling efisien untuk menyimpan kumpulan jawaban auto-save peserta ke tabel exam_answers tanpa menjalankan puluhan query terpisah?',
                    'options' => [
                        ['key' => 'A', 'text' => 'Bulk UPSERT (INSERT ... ON DUPLICATE KEY UPDATE)'],
                        ['key' => 'B', 'text' => 'DROP TABLE lalu CREATE TABLE'],
                        ['key' => 'C', 'text' => 'SELECT * tanpa WHERE'],
                        ['key' => 'D', 'text' => 'DELETE semua jawaban lalu insert satu per satu di loop PHP'],
                        ['key' => 'E', 'text' => 'ALTER TABLE setiap jawaban'],
                    ],
                    'correct_option' => 'A',
                    'points' => 8,
                ],
                [
                    'type' => 'mcq',
                    'body' => 'Di MySQL InnoDB, engine apakah yang mendukung transaksi ACID, row-level locking, dan foreign key?',
                    'options' => [
                        ['key' => 'A', 'text' => 'MyISAM'],
                        ['key' => 'B', 'text' => 'CSV'],
                        ['key' => 'C', 'text' => 'InnoDB'],
                        ['key' => 'D', 'text' => 'BLACKHOLE'],
                        ['key' => 'E', 'text' => 'MEMORY'],
                    ],
                    'correct_option' => 'C',
                    'points' => 8,
                ],
                [
                    'type' => 'mcq',
                    'body' => 'Berapa nilai desimal dari bilangan biner 101101?',
                    'options' => [
                        ['key' => 'A', 'text' => '43'],
                        ['key' => 'B', 'text' => '45'],
                        ['key' => 'C', 'text' => '47'],
                        ['key' => 'D', 'text' => '51'],
                        ['key' => 'E', 'text' => '53'],
                    ],
                    'correct_option' => 'B',
                    'points' => 8,
                ],
                [
                    'type' => 'mcq',
                    'body' => 'Manakah protokol lapisan aplikasi yang mengenkripsi komunikasi web antara browser peserta dan server ujian?',
                    'options' => [
                        ['key' => 'A', 'text' => 'HTTP'],
                        ['key' => 'B', 'text' => 'FTP'],
                        ['key' => 'C', 'text' => 'Telnet'],
                        ['key' => 'D', 'text' => 'HTTPS (TLS)'],
                        ['key' => 'E', 'text' => 'SNMP'],
                    ],
                    'correct_option' => 'D',
                    'points' => 8,
                ],
                [
                    'type' => 'mcq',
                    'body' => 'Apa tujuan utama menonaktifkan pengiriman kolom correct_option pada endpoint API peserta?',
                    'options' => [
                        ['key' => 'A', 'text' => 'Mengurangi ukuran font di layar'],
                        ['key' => 'B', 'text' => 'Mencegah peserta melihat kunci jawaban lewat Inspect Element / Network Tab'],
                        ['key' => 'C', 'text' => 'Membuat soal tampil vertikal'],
                        ['key' => 'D', 'text' => 'Menghapus soal esai secara otomatis'],
                        ['key' => 'E', 'text' => 'Mengganti bahasa aplikasi'],
                    ],
                    'correct_option' => 'B',
                    'points' => 8,
                ],
                [
                    'type' => 'mcq',
                    'body' => 'Perintah Nginx apakah yang membantu mengurangi beban koneksi ke PHP-FPM saat ribuan request aset statis (CSS/JS/gambar) masuk?',
                    'options' => [
                        ['key' => 'A', 'text' => 'Menonaktifkan gzip'],
                        ['key' => 'B', 'text' => 'Melayani aset statis langsung dari Nginx dengan Cache-Control'],
                        ['key' => 'C', 'text' => 'Meneruskan semua gambar ke MySQL'],
                        ['key' => 'D', 'text' => 'Mematikan keepalive'],
                        ['key' => 'E', 'text' => 'Menghapus file public/index.php'],
                    ],
                    'correct_option' => 'B',
                    'points' => 8,
                ],
                [
                    'type' => 'mcq',
                    'body' => 'Apa fungsi fitur single-device session lock (active_token) pada aplikasi ujian online?',
                    'options' => [
                        ['key' => 'A', 'text' => 'Mencegah 1 akun digunakan login bersamaan di dua perangkat berbeda'],
                        ['key' => 'B', 'text' => 'Menghapus jawaban peserta saat offline'],
                        ['key' => 'C', 'text' => 'Mempercepat resolusi monitor'],
                        ['key' => 'D', 'text' => 'Mengacak nama pengawas'],
                        ['key' => 'E', 'text' => 'Menggandakan durasi ujian'],
                    ],
                    'correct_option' => 'A',
                    'points' => 8,
                ],
                [
                    'type' => 'essay',
                    'body' => 'Jelaskan mengapa penyimpanan lokal di browser (localStorage) dikombinasikan dengan auto-save batching ke server sangat membantu saat koneksi Wi-Fi ruang ujian tidak stabil.',
                    'options' => null,
                    'correct_option' => null,
                    'points' => 10,
                ],
                [
                    'type' => 'essay',
                    'body' => 'Sebutkan minimal 3 langkah optimasi yang Anda terapkan jika server CBT Laravel + MySQL harus melayani 1.000 peserta secara bersamaan.',
                    'options' => null,
                    'correct_option' => null,
                    'points' => 10,
                ],
            ];

            foreach ($items as $idx => $item) {
                $exam->questions()->create([
                    'type' => $item['type'],
                    'body' => $item['body'],
                    'options' => $item['options'],
                    'correct_option' => $item['correct_option'],
                    'points' => $item['points'],
                    'order_no' => $idx + 1,
                ]);
            }
        }

        $exam->refreshQuestionCount();
        app(ExamCacheService::class)->warmExam($exam);

        Exam::query()->updateOrCreate(
            ['title' => 'Try Out Matematika Wajib'],
            [
                'subject' => 'Matematika',
                'description' => 'Jadwal ujian minggu depan. Token akan dibagikan pengawas 10 menit sebelum mulai.',
                'token' => 'MTK882',
                'duration_minutes' => 90,
                'starts_at' => now()->addDays(3)->setTime(8, 0),
                'ends_at' => now()->addDays(3)->setTime(11, 0),
                'is_published' => true,
                'shuffle_questions' => true,
                'shuffle_options' => true,
                'show_result' => false,
                'max_violations' => 3,
                'passing_score' => 75.00,
                'total_questions' => 0,
            ]
        );
    }
}
