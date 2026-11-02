<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class VpOtpSmsSender
{
    /**
     * Kirim OTP hanya ke nomor VP yang dikonfigurasi di VP_OTP_PHONE.
     *
     * Driver yang tersedia (VP_OTP_SMS_DRIVER):
     * - whatsapp_cloud : WhatsApp Cloud API (Meta) memakai template pesan autentikasi.
     * - generic_http   : gateway SMS dengan payload to, message, dan sender.
     * - log            : hanya menulis OTP ke storage/logs (pengembangan lokal).
     */
    public function send(string $otp): void
    {
        $phone = (string) config('services.vp_otp.phone');

        if (blank($phone)) {
            throw new RuntimeException('Nomor telepon VP belum dikonfigurasi.');
        }

        match (config('services.vp_otp.driver')) {
            'whatsapp_cloud' => $this->sendViaWhatsAppCloud($phone, $otp),
            'generic_http' => $this->sendViaGenericHttp($phone, $otp),
            default => $this->writeToLog($phone, $otp),
        };
    }

    /**
     * WhatsApp Cloud API mewajibkan pesan template untuk kontak yang belum
     * membalas dalam 24 jam, jadi OTP dikirim sebagai template kategori
     * Authentication yang sudah disetujui Meta.
     */
    private function sendViaWhatsAppCloud(string $phone, string $otp): void
    {
        $config = config('services.vp_otp.whatsapp');

        if (blank($config['token']) || blank($config['phone_number_id']) || blank($config['template'])) {
            throw new RuntimeException('Konfigurasi WhatsApp Cloud API belum lengkap (token, phone number ID, atau nama template).');
        }

        $components = [
            ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $otp]]],
        ];

        // Template Authentication dengan tombol "Salin kode" wajib menerima OTP di tombol index 0.
        if ($config['copy_code_button']) {
            $components[] = [
                'type' => 'button',
                'sub_type' => 'url',
                'index' => '0',
                'parameters' => [['type' => 'text', 'text' => $otp]],
            ];
        }

        $response = Http::timeout(15)
            ->acceptJson()
            ->withToken($config['token'])
            ->post("https://graph.facebook.com/{$config['api_version']}/{$config['phone_number_id']}/messages", [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $this->toInternationalNumber($phone),
                'type' => 'template',
                'template' => [
                    'name' => $config['template'],
                    'language' => ['code' => $config['language']],
                    'components' => $components,
                ],
            ]);

        if ($response->failed()) {
            Log::error('WhatsApp Cloud API gagal mengirim OTP VP.', [
                'status' => $response->status(),
                'error' => $response->json('error'),
            ]);

            throw new RuntimeException('Pengiriman OTP WhatsApp ke nomor VP gagal.');
        }
    }

    private function sendViaGenericHttp(string $phone, string $otp): void
    {
        $request = Http::timeout(15)->acceptJson();
        if (filled(config('services.vp_otp.token'))) {
            $request = $request->withToken(config('services.vp_otp.token'));
        }

        $response = $request->post(config('services.vp_otp.url'), [
            'to' => $phone,
            'message' => "Kode OTP AMS untuk otorisasi perubahan email: {$otp}. Berlaku ".config('services.vp_otp.expires_in_minutes').' menit. Jangan bagikan kode ini.',
            'sender' => config('services.vp_otp.sender'),
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Pengiriman OTP ke nomor VP gagal.');
        }
    }

    private function writeToLog(string $phone, string $otp): void
    {
        // Aman untuk pengembangan lokal; jangan gunakan driver ini di produksi.
        Log::info('VP email-change OTP generated (development driver).', [
            'recipient' => $phone,
            'otp' => $otp,
        ]);
    }

    /** 081234567890 / +62 812-3456-7890 → 6281234567890 (format yang diterima WhatsApp). */
    private function toInternationalNumber(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);

        return str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits;
    }
}
