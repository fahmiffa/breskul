<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class Whatsapp
{
    /**
     * Format a phone number to Indonesian international format (62...).
     */
    public function formatNumber(string $number): string
    {
        $number = preg_replace('/[^0-9]/', '', $number) ?? '';

        if (str_starts_with($number, '0')) {
            return '62' . substr($number, 1);
        }

        return $number;
    }

    /**
     * Send a WhatsApp text message via the configured WA gateway.
     */
    public function send(string $to, string $message): Response
    {
        return Http::withHeaders($this->headers())
            ->post($this->baseUrl() . '/api/whatsapp/send', [
                'phone'   => $this->formatNumber($to),
                'message' => $message,
            ]);
    }

    /**
     * Send password reset credentials to a user via WhatsApp.
     */
    public function sendResetPassword(User $user, string $password): Response
    {
        $message = "Lupa password Anda reset Berhasil\n username : " . $user->username . " \n Password : " . $password;

        return $this->send($user->nomor, $message);
    }

    /**
     * Check whether a phone number is registered on WhatsApp.
     *
     * @return array{success: bool, phone?: string, is_whatsapp?: bool, message?: string}
     */
    public function checkWhatsapp(string $phone): array
    {
        $formattedPhone = $this->formatNumber($phone);

        try {
            $response = Http::withHeaders($this->headers())
                ->post($this->baseUrl() . '/api/whatsapp/check', [
                    'phone' => $formattedPhone,
                ]);
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Gagal mengecek nomor WhatsApp',
            ];
        }

        if ($response->failed() || ! $response->json('success')) {
            return [
                'success' => false,
                'message' => 'Gagal mengecek nomor WhatsApp',
            ];
        }

        return [
            'success'     => true,
            'phone'       => $formattedPhone,
            'is_whatsapp' => (bool) $response->json('data.results.is_on_whatsapp'),
        ];
    }

    private function baseUrl(): string
    {
        return rtrim((string) (config('services.whatsapp.url') ?? env('URL_WA')), '/');
    }

    /**
     * @return array<string, mixed>
     */
    private function headers(): array
    {
        return [
            'Content-Type' => 'application/json',
            'Accept'       => 'application/json',
            'X-API-Key'    => config('services.whatsapp.X-API-Key'),
        ];
    }
}
