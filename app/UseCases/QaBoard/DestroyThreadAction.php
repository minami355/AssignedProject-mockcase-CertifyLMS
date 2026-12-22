<?php

declare(strict_types=1);

namespace App\UseCases\QaBoard;

use App\Enums\UserRole;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class DestroyThreadAction
{
    public function __invoke(User $user, QaThread $thread): void
    {
        DB::transaction(function () use ($user, $thread) {
            $locked = QaThread::query()->lockForUpdate()->findOrFail($thread->id);
            Gate::forUser($user)->authorize('delete', $locked);
            if ($user->role !== UserRole::Admin && $locked->replies()->exists()) {
                throw new ConflictHttpException('回答が付いているスレッドは削除できません。');
            }
            $locked->delete();
        });
    }
}
