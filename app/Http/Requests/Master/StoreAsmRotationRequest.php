<?php

namespace App\Http\Requests\Master;

class StoreAsmRotationRequest extends AsmRotationFormRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $this->merge(['end_previous' => $this->boolean('end_previous')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->fullRules() + [
            'end_previous' => ['boolean'],
        ];
    }
}
