<?php

namespace App\Http\Requests\Master;

use App\Services\ApprovalInboxService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tolak pengajuan: catatan wajib, karena pengajuan dikembalikan ke pengaju untuk direvisi.
 */
class RejectApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isMaster();
    }

    protected function prepareForValidation(): void
    {
        // Jenis tidak dikenal -> 404 sebelum validasi catatan.
        app(ApprovalInboxService::class)->handler((string) $this->route('type'));

        $this->merge(['note' => is_string($this->input('note')) ? trim($this->input('note')) : $this->input('note')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'note' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'note.required' => 'Catatan penolakan wajib diisi.',
            'note.string' => 'Catatan penolakan tidak valid.',
            'note.min' => 'Catatan penolakan minimal 5 karakter.',
            'note.max' => 'Catatan penolakan maksimal 1.000 karakter.',
        ];
    }
}
