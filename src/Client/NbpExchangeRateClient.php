<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Client;

use Pszewczyk\Reconciliation\Dto\ExchangeRateQuote;
use Pszewczyk\Reconciliation\Enum\Currency;
use Pszewczyk\Reconciliation\Http\HttpException;
use Pszewczyk\Reconciliation\Http\HttpTransportInterface;

final class NbpExchangeRateClient
{
    public function __construct(
        private readonly HttpTransportInterface $http,
        private readonly string $baseUrl = 'https://api.nbp.pl',
    ) {
    }

    public function fetchMidRate(Currency $currency): ExchangeRateQuote
    {
        if ($currency === Currency::PLN) {
            return new ExchangeRateQuote(Currency::PLN, 1.0, 'LOCAL', gmdate('Y-m-d'));
        }

        $url = rtrim($this->baseUrl, '/') . '/api/exchangerates/rates/a/' . $currency->value . '/?format=json';
        $res = $this->http->request('GET', $url, ['Accept' => 'application/json']);

        if ($res->statusCode >= 500 || $res->statusCode === 429) {
            throw new HttpException('NBP upstream transient error: HTTP ' . $res->statusCode, $res->statusCode, true);
        }
        if ($res->statusCode !== 200) {
            throw new HttpException('NBP returned HTTP ' . $res->statusCode, $res->statusCode, false);
        }

        $decoded = json_decode($res->body, true);
        if (!is_array($decoded) || !isset($decoded['rates'][0]['mid'])) {
            throw new HttpException('Malformed NBP JSON response', $res->statusCode, false);
        }

        $row = $decoded['rates'][0];
        return new ExchangeRateQuote(
            currency: $currency,
            midRate: (float) $row['mid'],
            tableNumber: (string) ($row['no'] ?? 'UNKNOWN'),
            effectiveDate: (string) ($row['effectiveDate'] ?? ''),
        );
    }
}
