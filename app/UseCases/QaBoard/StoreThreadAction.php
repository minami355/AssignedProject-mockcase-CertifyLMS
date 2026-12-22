<?php

declare(strict_types=1);

namespace App\UseCases\QaBoard;

use App\Enums\CertificationStatus;
use App\Models\Certification;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class StoreThreadAction
{
    public function __invoke(User $user, array $data): QaThread
    {
        return DB::transaction(function () use ($user, $data) {
            Gate::forUser($user)->authorize('create', QaThread::class);
            $certification = Certification::query()->lockForUpdate()->findOrFail($data['certification_id']);
            abort_unless($certification->status === CertificationStatus::Published, 403);

            return QaThread::create([
                'certification_id' => $certification->id,
                'user_id' => $user->id,
                'title' => $data['title'],
                'body' => $data['body'],
            ]);
        });
    }
}
