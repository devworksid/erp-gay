<?php

namespace App\Http\Requests\Asm;

class StoreSalesRotationRequest extends SalesRotationFormRequest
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
