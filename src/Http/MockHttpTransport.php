<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Http;

final class MockHttpTransport implements HttpTransportInterface
{
    /** @var array<string, list<HttpResponse|HttpException>> */
    private array $queues = [];

    /** @var list<array{method: string, url: string, body: ?string}> */
    public array $recorded = [];

    public function enqueue(string $urlSubstring, HttpResponse|HttpException $outcome): void
    {
        $this->queues[$urlSubstring][] = $outcome;
    }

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
        $this->recorded[] = ['method' => $method, 'url' => $url, 'body' => $body];

        foreach ($this->queues as $needle => &$queue) {
            if (str_contains($url, $needle) && count($queue) > 0) {
                $next = array_shift($queue);
                if ($next instanceof HttpException) {
                    throw $next;
                }
                return $next;
            }
        }

        throw new HttpException('No mock response queued for URL: ' . $url, 404, false);
    }
}
