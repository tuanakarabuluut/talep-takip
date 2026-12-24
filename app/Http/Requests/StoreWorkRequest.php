<?php

namespace App\Http\Requests;

use App\Enums\RequestType;
use App\Models\WorkRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class StoreWorkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', WorkRequest::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'type' => ['required', Rule::enum(RequestType::class)],
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,docx,xlsx'],
        ];

        // Her talep türü yalnızca kendi alanlarını kabul eder.
        return $rules + match (RequestType::tryFrom((string) $this->input('type'))) {
            RequestType::Leave => [
                'start_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:today'],
                'end_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:start_date', $this->sameYear(...)],
            ],
            RequestType::Material => [
                'quantity' => ['required', 'integer', 'between:1,10000'],
                'amount' => ['required', 'numeric', 'between:0,9999999', 'decimal:0,2'],
            ],
            default => [],
        };
    }

    /** İzin hakkı yıllık olduğu için bir talep iki yıla yayılamaz. */
    private function sameYear(string $attribute, mixed $value, \Closure $fail): void
    {
        $start = $this->input('start_date');

        if (is_string($start) && Carbon::hasFormat($start, 'Y-m-d') && substr($start, 0, 4) !== substr((string) $value, 0, 4)) {
            $fail('İzin aynı yıl içinde bitmeli. Yeni yıla sarkan günler için ayrı talep aç.');
        }
    }
}
