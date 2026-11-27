<?php

namespace App\Http\Requests\Master;

use App\Models\MessageAttachment;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Balas percakapan Message Box: pesan wajib (maks. 5.000) + lampiran opsional
 * (maks. 3 file, JPG/PNG/WEBP/PDF, maks. 5 MB per file).
 */
class ReplyMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isMaster();
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim($this->input('body'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:'.MessageAttachment::MAX_FILES],
            'attachments.*' => ['file', 'mimes:'.implode(',', MessageAttachment::EXTENSIONS), 'max:'.MessageAttachment::MAX_KB],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'body.required' => 'Pesan wajib diisi.',
            'body.string' => 'Pesan tidak valid.',
            'body.max' => 'Pesan maksimal 5.000 karakter.',
            'attachments.array' => 'Lampiran tidak valid.',
            'attachments.max' => 'Lampiran maksimal '.MessageAttachment::MAX_FILES.' file.',
            'attachments.*.file' => 'Lampiran gagal diunggah.',
            'attachments.*.mimes' => 'Lampiran harus berupa JPG, PNG, WEBP, atau PDF.',
            'attachments.*.max' => 'Ukuran lampiran maksimal 5 MB per file.',
        ];
    }

    /** @return list<\Illuminate\Http\UploadedFile> */
    public function uploadedFiles(): array
    {
        return array_values(array_filter((array) $this->file('attachments', [])));
    }
}
