<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GstinRules
{
    public const PATTERN = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/';

    /**
     * Normalize GSTIN input before validation/persist.
     */
    public static function normalize(?string $value): ?string
    {
        $gstin = strtoupper(trim((string) $value));

        return $gstin === '' ? null : $gstin;
    }

    /**
     * @return array<int, mixed>
     */
    public static function forParty(Request $request): array
    {
        return [
            Rule::requiredIf(fn () => $request->boolean('is_gst_registered')),
            'nullable',
            'string',
            'size:15',
            'regex:'.self::PATTERN,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'gst_number.required' => 'GSTIN is required when GST Registered is checked.',
            'gst_number.size' => 'GSTIN must be exactly 15 characters.',
            'gst_number.regex' => 'Enter a valid 15-character GSTIN (e.g. 22AAAAA0000A1Z5).',
        ];
    }
}
