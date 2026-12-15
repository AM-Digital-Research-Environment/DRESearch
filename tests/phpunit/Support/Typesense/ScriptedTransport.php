<?php

declare(strict_types=1);

namespace DRESearch\Test\Support\Typesense;

use DRESearch\Search\TypesenseClientProvider;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Typesense\Client;

/**
 * A PSR-18 transport under a real `Typesense\Client`, for code that reaches
 * surfaces {@see FakeTypesense} does not model (health, stopwords, synonym
 * sets, analytics rules). It answers every request from a short script and
 * logs what was asked: `/health` is ready, anything unscripted is an empty
 * 200. Nothing leaves the process.
 */
final class ScriptedTransport implements ClientInterface
{
    /** @var list<string> every request as "METHOD /path", in order */
    public array $requests = [];

    /** @var array<string,array{0:int,1:string}> regex on "METHOD /path" => [status, JSON body] */
    public array $answers = [];

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $line = $request->getMethod() . ' ' . $request->getUri()->getPath();
        $this->requests[] = $line;
        foreach ($this->answers as $pattern => [$status, $body]) {
            if (preg_match($pattern, $line) === 1) {
                return new Response($status, ['Content-Type' => 'application/json'], $body);
            }
        }
        return new Response(200, ['Content-Type' => 'application/json'], $line === 'GET /health' ? '{"ok":true}' : '{}');
    }

    public function client(): Client
    {
        return new Client([
            'api_key' => 'test',
            'num_retries' => 0,
            'retry_interval_seconds' => 0,
            'client' => $this,
            'nodes' => [['host' => 'typesense.test', 'port' => '8108', 'protocol' => 'http']],
        ]);
    }

    /**
     * A configured provider whose clients talk to this transport. The provider
     * is final and builds its own Guzzle client, so the resolved clients are
     * set in its private slots, as a first call would leave them.
     */
    public function provider(): TypesenseClientProvider
    {
        $provider = new TypesenseClientProvider('typesense.test', 8108, 'http', 'test');
        $client = $this->client();
        foreach (['client' => $client, 'resolved' => true, 'indexClient' => $client, 'indexResolved' => true] as $slot => $value) {
            (new \ReflectionProperty($provider, $slot))->setValue($provider, $value);
        }
        return $provider;
    }

    /** @return list<string> the requests whose line matches a regex */
    public function matching(string $pattern): array
    {
        return array_values(array_filter($this->requests, static fn(string $line): bool => preg_match($pattern, $line) === 1));
    }
}
