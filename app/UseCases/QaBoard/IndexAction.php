<?php

declare(strict_types=1);

namespace App\UseCases\QaBoard;

use App\Enums\QaThreadStatus;
use App\Models\QaThread;
use App\Models\User;
use App\Services\QaBoardAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class IndexAction
{
    public function __invoke(User $user, array $filters): LengthAwarePaginator
    {
        $certificationId = $filters['certification_id'] ?? null;
        if ($certificationId) {
            abort_unless(app(QaBoardAccess::class)->canView($user, $certificationId), 403);
        }

        return QaThread::query()->forUser($user)
            ->with(['user', 'certification'])->withCount('replies')
            ->when($certificationId, fn (Builder $query) => $query->where('certification_id', $certificationId))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where(
                'status', $status === 'resolved' ? QaThreadStatus::Resolved : QaThreadStatus::Open
            ))
            ->when(isset($filters['keyword']) && $filters['keyword'] !== '', function (Builder $query) use ($filters) {
                $keyword = '%'.addcslashes($filters['keyword'], '\\%_').'%';
                $query->where(fn (Builder $match) => $match
                    ->where('title', 'like', $keyword)
                    ->orWhere('body', 'like', $keyword)
                    ->orWhereHas('replies', fn (Builder $reply) => $reply->where('body', 'like', $keyword)));
            })
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(20)->withQueryString();
    }
}
