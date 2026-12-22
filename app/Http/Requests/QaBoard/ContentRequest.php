<?php

declare(strict_types=1);

namespace App\Http\Requests\QaBoard;

use Illuminate\Foundation\Http\FormRequest;

abstract class ContentRequest extends FormRequest
{
    protected function textRules(int $max): array
    {
        return ['bail', 'required', 'string', 'max:'.$max, function ($attribute, $value, $fail) {
            if (! preg_match('/[^\s\p{Z}]/u', $value)) {
                $fail('空白のみの入力はできません。');
            }
        }];
    }
}
