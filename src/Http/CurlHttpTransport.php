<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Http;

final class CurlHttpTransport implements HttpTransportInterface
{
    /**
     * @param array<string, string> $headers
     */
    public function request(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        int $timeoutSeconds = 5,
    ): HttpResponse {
        if (!function_exists('curl_init')) {
            throw new HttpException('ext-curl is required for live HTTP requests', null, false);
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new HttpException('Failed to initialize cURL handle', null, true);
        }

        $formattedHeaders = [];
        foreach ($headers as $k => $v) {
            $formattedHeaders[] = $k . ': ' . $v;
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_HTTPHEADER => $formattedHeaders,
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new HttpException('cURL transport error: ' . $err, null, true);
        }

        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return new HttpResponse($status, (string) $raw);
    }
}
