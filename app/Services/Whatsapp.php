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
        $baseUrl = rtrim((string) (config('services.whatsapp.url') ?? env('URL_WA')), '/');

        return Http::withHeaders([
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
            'X-API-Key'     => config('services.whatsapp.X-API-Key'),
        ])->post($baseUrl . '/api/whatsapp/send', [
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
}
