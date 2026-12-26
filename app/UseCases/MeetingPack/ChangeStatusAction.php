<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ChangeStatusAction
{
    public function __invoke(MeetingPack $plan, User $admin, MeetingPackStatus $target): void
    {
        DB::transaction(function () use ($plan, $admin, $target): void {
            $locked = MeetingPack::query()->lockForUpdate()->findOrFail($plan->id);
            [$source, $message] = match ($target) {
                MeetingPackStatus::Published => [MeetingPackStatus::Draft, '下書きの面談パックのみ公開できます。'],
                MeetingPackStatus::Archived => [MeetingPackStatus::Published, '公開中の面談パックのみアーカイブできます。'],
                MeetingPackStatus::Draft => [MeetingPackStatus::Archived, 'アーカイブ済みの面談パックのみ下書きへ戻せます。'],
            };

            if ($locked->status !== $source) {
                throw new ConflictHttpException($message);
            }

            $locked->update(['status' => $target, 'updated_by_user_id' => $admin->id]);
        });
    }
}
