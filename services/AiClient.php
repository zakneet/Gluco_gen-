<?php
declare(strict_types=1);

namespace GlucoGen\Services;

/** REST client for the local Python AI service. */
final class AiClient
{
    /** @return array{ok:bool, status:int, data:?array, error:?string} */
    public static function request(string $method, string $path, ?array $body = null, ?int $timeout = null): array
    {
        $ch = curl_init(rtrim((string) config('ai.url'), '/') . $path);
        $headers = ['Accept: application/json', 'X-AI-Token: ' . config('ai.token')];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => $timeout ?? (int) config('ai.timeout'),
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'Service IA injoignable (' . ($err ?: 'délai dépassé') . '). Démarrez python_ai/app.py.'];
        }
        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            return ['ok' => false, 'status' => $status, 'data' => null, 'error' => 'Réponse invalide du service IA.'];
        }
        if ($status >= 400 || empty($data['ok'])) {
            return ['ok' => false, 'status' => $status, 'data' => $data, 'error' => (string) ($data['error'] ?? 'Erreur du service IA.')];
        }
        return ['ok' => true, 'status' => $status, 'data' => $data, 'error' => null];
    }

    public static function health(): array
    {
        return self::request('GET', '/health', null, 3);
    }

    public static function modelInfo(): array
    {
        return self::request('GET', '/model', null, 5);
    }
}
