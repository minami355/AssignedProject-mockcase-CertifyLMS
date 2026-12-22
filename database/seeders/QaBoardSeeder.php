<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\QaThreadStatus;
use App\Models\Certification;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Database\Seeder;

class QaBoardSeeder extends Seeder
{
    public function run(): void
    {
        $student = User::where('email', 'student@certify-lms.test')->firstOrFail();
        foreach (Certification::published()->get() as $certification) {
            for ($i = 1; $i <= 5; $i++) {
                $createdAt = now()->subDays($i);
                $thread = QaThread::firstOrCreate([
                    'certification_id' => $certification->id,
                    'user_id' => $student->id,
                    'title' => $certification->name.'の学習についての質問 '.$i,
                ], [
                    'body' => '教材を復習しています。理解を深めるための学習方法を教えてください。',
                    'status' => $i % 2 === 0 ? QaThreadStatus::Resolved : QaThreadStatus::Open,
                    'resolved_at' => $i % 2 === 0 ? $createdAt->copy()->addHours(3) : null,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);
                if ($thread->wasRecentlyCreated && $i % 2 === 0) {
                    $author = $certification->coaches()->first() ?? $student;
                    for ($j = 1; $j <= $i / 2; $j++) {
                        $thread->replies()->create([
                            'user_id' => $author->id,
                            'body' => '具体例と照らし合わせて復習してみてください。補足 '.$j,
                            'created_at' => $createdAt->copy()->addHours($j),
                            'updated_at' => $createdAt->copy()->addHours($j),
                        ]);
                    }
                }
            }
        }
    }
}
