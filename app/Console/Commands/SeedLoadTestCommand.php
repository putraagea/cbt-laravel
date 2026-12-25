<?php

namespace App\Console\Commands;

use App\Models\Exam;
use App\Models\Question;
use App\Models\User;
use App\Services\ExamCacheService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class SeedLoadTestCommand extends Command
{
    protected $signature = 'cbt:seed-loadtest {--users=1000 : Jumlah peserta uji} {--questions=50 : Jumlah soal pilihan ganda}';

    protected $description = 'Buat 1.000 peserta uji dan 1 paket ujian 50 soal untuk simulasi beban (load test)';

    public function handle(ExamCacheService $cache): int
    {
        $totalUsers = max(10, (int) $this->option('users'));
        $totalQuestions = max(5, (int) $this->option('questions'));

        $this->info("Menyiapkan {$totalUsers} peserta uji dan {$totalQuestions} soal...");

        $passwordHash = Hash::make('loadtest123');
        $now = now();
        $rows = [];
        $classes = ['XII-IPA-1', 'XII-IPA-2', 'XII-IPA-3', 'XII-IPS-1', 'XII-IPS-2', 'XII-IPS-3'];

        for ($i = 1; $i <= $totalUsers; $i++) {
            $num = str_pad((string) $i, 4, '0', STR_PAD_LEFT);
            $rows[] = [
                'name' => "Peserta Uji {$num}",
                'username' => "LT{$num}",
                'email' => null,
                'password' => $passwordHash,
                'role' => User::ROLE_STUDENT,
                'classroom' => $classes[($i - 1) % count($classes)],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 250) as $chunk) {
            User::query()->upsert($chunk, ['username'], ['name', 'classroom', 'password', 'is_active', 'updated_at']);
        }

        $exam = Exam::query()->updateOrCreate(
            ['title' => 'Simulasi Load Test 1000 Peserta'],
            [
                'subject' => 'Uji Kapasitas CBT',
                'description' => 'Paket ujian simulasi beban tinggi untuk pengujian 1.000 peserta bersamaan.',
                'token' => 'LOAD99',
                'duration_minutes' => 90,
                'starts_at' => now()->subHour(),
                'ends_at' => now()->addDays(30),
                'is_published' => true,
                'shuffle_questions' => true,
                'shuffle_options' => true,
                'show_result' => true,
                'max_violations' => 0,
                'passing_score' => 70,
                'total_questions' => $totalQuestions,
            ]
        );

        if ($exam->questions()->count() < $totalQuestions) {
            $exam->questions()->delete();
            $qRows = [];
            for ($i = 1; $i <= $totalQuestions; $i++) {
                $options = [
                    ['key' => 'A', 'text' => "Pilihan A untuk soal nomor {$i}"],
                    ['key' => 'B', 'text' => "Pilihan B untuk soal nomor {$i}"],
                    ['key' => 'C', 'text' => "Pilihan C untuk soal nomor {$i}"],
                    ['key' => 'D', 'text' => "Pilihan D untuk soal nomor {$i}"],
                    ['key' => 'E', 'text' => "Pilihan E untuk soal nomor {$i}"],
                ];
                $correct = ['A', 'B', 'C', 'D', 'E'][($i - 1) % 5];
                $qRows[] = [
                    'exam_id' => $exam->id,
                    'type' => Question::TYPE_MCQ,
                    'body' => "Soal simulasi nomor {$i}: Manakah pernyataan yang paling tepat mengenai optimasi basis data MySQL dan cache Redis pada aplikasi CBT berskala 1.000 peserta bersamaan?",
                    'image_path' => null,
                    'options' => json_encode($options, JSON_UNESCAPED_UNICODE),
                    'correct_option' => $correct,
                    'points' => 2,
                    'order_no' => $i,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($qRows, 100) as $chunk) {
                Question::query()->insert($chunk);
            }
        }

        $exam->refreshQuestionCount();
        $cache->warmExam($exam);

        $this->newLine();
        $this->info('Selesai!');
        $this->line("Exam ID  : {$exam->id}");
        $this->line("Token    : {$exam->token}");
        $this->line("Peserta  : LT0001 s.d. LT" . str_pad((string) $totalUsers, 4, '0', STR_PAD_LEFT));
        $this->line("Password : loadtest123");

        return self::SUCCESS;
    }
}
