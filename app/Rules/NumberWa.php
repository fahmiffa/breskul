<?php

namespace App\Rules;

use App\Services\Whatsapp;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NumberWa implements ValidationRule
{
    public function __construct(
        private ?Whatsapp $whatsapp = null,
    ) {}

    /**
     * Run the validation rule.
     *
     * @param  \Closure(string, ?string=): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $number = (string) $value;

        if (! str_starts_with($number, '0')) {
            $fail('Nomor tidak valid');

            return;
        }

        $whatsapp = $this->whatsapp ?? app(Whatsapp::class);
        $result   = $whatsapp->checkWhatsapp($number);

        if (! ($result['success'] ?? false)) {
            $fail($result['message'] ?? 'Gagal mengecek nomor WhatsApp');

            return;
        }

        if (! ($result['is_whatsapp'] ?? false)) {
            $fail('Nomor WhatsApp tidak valid');
        }
    }
}
