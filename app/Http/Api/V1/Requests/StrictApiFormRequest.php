<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

abstract class StrictApiFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    abstract protected function allowedKeys(): array;

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $unknownKeys = array_diff(array_keys($this->all()), $this->allowedKeys());

            foreach ($unknownKeys as $unknownKey) {
                $validator->errors()->add(
                    $unknownKey,
                    sprintf('The field "%s" is not allowed.', $unknownKey),
                );
            }
        });
    }
}
