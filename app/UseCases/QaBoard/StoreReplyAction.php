<?php

declare(strict_types=1);

namespace App\UseCases\QaBoard;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class StoreReplyAction
{
    public function __invoke(User $user, QaThread $thread, array $data): QaReply
    {
        return DB::transaction(function () use ($user, $thread, $data) {
            // 質問削除と同じ親行をロックし、回答数確認後の投稿との競合を防ぐ。
            $locked = QaThread::query()->lockForUpdate()->findOrFail($thread->id);
            Gate::forUser($user)->authorize('create', [QaReply::class, $locked]);

            return $locked->replies()->create(['user_id' => $user->id, 'body' => $data['body']]);
        });
    }
}
