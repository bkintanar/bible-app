<?php

namespace App\Http\Requests;

use App\Http\Traits\ApiResponseTrait;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class VerseContentRequest extends FormRequest
{
    use ApiResponseTrait;

    public function validationData(): array
    {
        return $this->query();
    }

    public function rules(): array
    {
        return [
            'markup' => ['sometimes', 'required', 'string', 'in:0,1,true,false'],
        ];
    }

    public function includesMarkup(): bool
    {
        return in_array($this->validated('markup'), ['1', 'true'], true);
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException($this->errorResponse('Validation failed', 422, $validator->errors()));
    }
}
