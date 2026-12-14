<?php

namespace App\Services\Sianida;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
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
     * Verifikasi username/password siswa atau guru.
     *
     * @return SianidaAkun|null null bila kredensial ditolak
     *
     * @throws SianidaAccessDeniedException kredensial benar tetapi tidak boleh masuk LMS
     * @throws SianidaUnavailableException Sianida tidak bisa dihubungi / salah konfigurasi
     */
    public function verify(string $username, string $password): ?SianidaAkun
    {
        $request = $this->request();

        try {
            $response = $request
                ->asJson()
                // Ulangi sekali hanya untuk galat koneksi, bukan untuk respons 4xx/5xx.
                ->retry(2, 200, fn (Throwable $e) => $e instanceof ConnectionException, throw: false)
                ->post('/api/lms/verify', [
                    'username' => $username,
                    'password' => $password,
                ]);
        } catch (ConnectionException $e) {
            Log::warning('sianida-sso: tidak dapat terhubung', ['error' => $e->getMessage()]);

            throw new SianidaUnavailableException('Sianida tidak dapat dihubungi.', previous: $e);
        }

        return $this->handle($response);
    }

    /**
     * Daftar akun guru di Sianida (tanpa password), untuk menautkan akun guru LMS lama.
     *
     * @return list<array{user_id: string, guru_id: string, username: string, name: string, email: string|null, nip: string|null, is_aktif: bool}>
     *
     * @throws SianidaUnavailableException
     */
    public function guruList(): array
    {
        try {
            $response = $this->request()->timeout(30)->get('/api/lms/guru');
        } catch (ConnectionException $e) {
            throw new SianidaUnavailableException('Sianida tidak dapat dihubungi.', previous: $e);
        }

        if (! $response->successful() || ! is_array($response->json('guru'))) {
            throw new SianidaUnavailableException("Respons Sianida tidak terduga ({$response->status()}).");
        }

        return array_values(collect((array) $response->json('guru'))
            ->filter(fn ($g) => is_array($g) && is_string($g['user_id'] ?? null) && is_string($g['username'] ?? null))
            ->map(fn (array $g) => [
                'user_id' => (string) $g['user_id'],
                'guru_id' => (string) ($g['guru_id'] ?? ''),
                'username' => (string) $g['username'],
                'name' => (string) ($g['name'] ?? $g['username']),
                'email' => is_string($g['email'] ?? null) && $g['email'] !== '' ? $g['email'] : null,
                'nip' => is_scalar($g['nip'] ?? null) && $g['nip'] !== '' ? (string) $g['nip'] : null,
                'is_aktif' => (bool) ($g['is_aktif'] ?? false),
            ])
            ->all());
    }

    private function request(): PendingRequest
    {
        $url = rtrim((string) config('services.sianida.url'), '/');
        $secret = (string) config('services.sianida.secret');

        if ($url === '' || $secret === '') {
            Log::error('sianida-sso: SIANIDA_URL atau SIANIDA_LMS_SECRET belum diisi');

            throw new SianidaUnavailableException('SSO Sianida belum dikonfigurasi.');
        }

        return Http::baseUrl($url)
            ->acceptJson()
            ->withHeaders(['X-LMS-Secret' => $secret])
            ->connectTimeout(3)
            ->timeout(max(1, (int) config('services.sianida.timeout', 5)));
    }

    private function handle(Response $response): ?SianidaAkun
    {
        if ($response->status() === 401 && $response->json('message') !== 'Unauthorized') {
            return null;
        }

        if ($response->status() === 422) {
            return null;
        }

        if ($response->status() === 403) {
            throw new SianidaAccessDeniedException((string) ($response->json('reason') ?? SianidaAccessDeniedException::BUKAN_SISWA_ATAU_GURU));
        }

        if ($response->successful() && is_string($response->json('user_id')) && is_string($response->json('username'))) {
            return SianidaAkun::fromResponse((array) $response->json());
        }

        // 401 "Unauthorized" = secret LMS salah; 429, 5xx, atau isi tidak dikenal.
        Log::error('sianida-sso: respons tidak terduga', ['status' => $response->status()]);

        throw new SianidaUnavailableException("Respons Sianida tidak terduga ({$response->status()}).");
    }
}
