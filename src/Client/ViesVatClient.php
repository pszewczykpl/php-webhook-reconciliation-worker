<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Client;

use Pszewczyk\Reconciliation\Dto\VatValidationResult;
use Pszewczyk\Reconciliation\Http\HttpException;
use Pszewczyk\Reconciliation\Http\HttpTransportInterface;

final class ViesVatClient
{
    public function __construct(
        private readonly HttpTransportInterface $http,
        private readonly string $baseUrl = 'https://ec.europa.eu/taxation_customs/vies/rest-api',
    ) {
    }

    public function validate(string $fullVatId): VatValidationResult
    {
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $fullVatId) ?? '');
        if (strlen($normalized) < 4) {
            throw new HttpException('Invalid EU VAT ID format: ' . $fullVatId, 400, false);
        }

        $country = substr($normalized, 0, 2);
        $number = substr($normalized, 2);

        $url = rtrim($this->baseUrl, '/') . '/ms/' . rawurlencode($country) . '/vat/' . rawurlencode($number);
        $res = $this->http->request('GET', $url, ['Accept' => 'application/json']);

        if ($res->statusCode >= 500 || $res->statusCode === 429) {
            throw new HttpException('VIES transient error: HTTP ' . $res->statusCode, $res->statusCode, true);
        }
        if ($res->statusCode !== 200) {
            throw new HttpException('VIES returned HTTP ' . $res->statusCode, $res->statusCode, false);
        }

        $decoded = json_decode($res->body, true);
        if (!is_array($decoded) || !array_key_exists('isValid', $decoded)) {
            throw new HttpException('Malformed VIES JSON response', $res->statusCode, false);
        }

        return new VatValidationResult(
            countryCode: $country,
            vatNumber: $number,
            valid: (bool) $decoded['isValid'],
            traderName: isset($decoded['name']) && is_string($decoded['name']) ? $decoded['name'] : null,
        );
    }
}
