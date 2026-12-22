<?php

declare(strict_types=1);

namespace App\Http\Requests\QaBoard;

use App\Enums\CertificationStatus;
use App\Models\QaThread;
use Illuminate\Validation\Rule;

class StoreThreadRequest extends ContentRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', QaThread::class);
    }

    public function rules(): array
    {
        return [
            'certification_id' => ['required', 'ulid', Rule::exists('certifications', 'id')->where('status', CertificationStatus::Published->value)],
            'title' => $this->textRules(200),
            'body' => $this->textRules(5000),
        ];
    }
}
