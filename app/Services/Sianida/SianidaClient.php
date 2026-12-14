<?php

namespace App\Services\Sianida;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Klien server-to-server ke Sianida. Password dan secret tidak pernah ditulis ke log.
 */
class SianidaClient
{
    /**
     * Verifikasi username/password siswa.
     *
     * @return SianidaSiswa|null null bila kredensial ditolak
     *
     * @throws SianidaAccessDeniedException kredensial benar tetapi bukan siswa aktif
     * @throws SianidaUnavailableException Sianida tidak bisa dihubungi / salah konfigurasi
     */
    public function verifySiswa(string $username, string $password): ?SianidaSiswa
    {
        $url = rtrim((string) config('services.sianida.url'), '/');
        $secret = (string) config('services.sianida.secret');

        if ($url === '' || $secret === '') {
            Log::error('sianida-sso: SIANIDA_URL atau SIANIDA_LMS_SECRET belum diisi');

            throw new SianidaUnavailableException('SSO Sianida belum dikonfigurasi.');
        }

        try {
            $response = Http::baseUrl($url)
                ->acceptJson()
                ->asJson()
                ->withHeaders(['X-LMS-Secret' => $secret])
                ->connectTimeout(3)
                ->timeout(max(1, (int) config('services.sianida.timeout', 5)))
                // Ulangi sekali hanya untuk galat koneksi, bukan untuk respons 4xx/5xx.
                ->retry(2, 200, fn (Throwable $e) => $e instanceof ConnectionException, throw: false)
                ->post('/api/lms/verify-siswa', [
                    'username' => $username,
                    'password' => $password,
                ]);
        } catch (ConnectionException $e) {
            Log::warning('sianida-sso: tidak dapat terhubung', ['error' => $e->getMessage()]);

            throw new SianidaUnavailableException('Sianida tidak dapat dihubungi.', previous: $e);
        }

        return $this->handle($response);
    }

    private function handle(Response $response): ?SianidaSiswa
    {
        if ($response->status() === 401 && $response->json('message') !== 'Unauthorized') {
            return null;
        }

        if ($response->status() === 422) {
            return null;
        }

        if ($response->status() === 403) {
            throw new SianidaAccessDeniedException((string) ($response->json('reason') ?? SianidaAccessDeniedException::BUKAN_SISWA));
        }

        if ($response->successful() && is_string($response->json('user_id')) && is_string($response->json('username'))) {
            return SianidaSiswa::fromResponse((array) $response->json());
        }

        // 401 "Unauthorized" = secret LMS salah; 429, 5xx, atau isi tidak dikenal.
        Log::error('sianida-sso: respons tidak terduga', ['status' => $response->status()]);

        throw new SianidaUnavailableException("Respons Sianida tidak terduga ({$response->status()}).");
    }
}
