<?php

declare(strict_types=1);

namespace App\Infrastructure\Search;

use App\Domain\Contracts\SearcherInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * HTTP adapter for Meilisearch full-text & typo-tolerant catalog indexing (RF4.1 / RNF4.3).
 */
class MeilisearchSearcher implements SearcherInterface
{
    public function __construct(
        private string $host,
        private string $apiKey = '',
        private string $indexName = 'works',
        private float $timeoutSeconds = 1.5,
    ) {
        $this->host = rtrim($this->host, '/');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function search(string $query, array $filters = [], int $limit = 20, int $offset = 0): array
    {
        $payload = [
            'q' => $query,
            'limit' => max(1, $limit),
            'offset' => max(0, $offset),
            'attributesToRetrieve' => ['id'],
        ];

        $filterExpressions = [];
        if (! empty($filters['branch_id'])) {
            $filterExpressions[] = 'branch_ids = '.((int) $filters['branch_id']);
        }
        if (! empty($filters['status'])) {
            $safeStatus = preg_replace('/[^a-z_]/', '', (string) $filters['status']);
            if ($safeStatus !== '') {
                $filterExpressions[] = "statuses = \"{$safeStatus}\"";
            }
        }
        if (! empty($filterExpressions)) {
            $payload['filter'] = implode(' AND ', $filterExpressions);
        }

        try {
            $response = $this->httpClient()->post(
                "{$this->host}/indexes/{$this->indexName}/search",
                $payload
            );
        } catch (ConnectionException $e) {
            throw new SearchEngineUnavailableException(
                'Meilisearch connection failed: '.$e->getMessage(),
                previous: $e
            );
        } catch (Throwable $e) {
            throw new SearchEngineUnavailableException(
                'Meilisearch request error: '.$e->getMessage(),
                previous: $e
            );
        }

        if (! $response->successful()) {
            throw new SearchEngineUnavailableException(
                "Meilisearch returned HTTP {$response->status()}."
            );
        }

        $body = $response->json();
        $hits = is_array($body['hits'] ?? null) ? $body['hits'] : [];
        $workIds = [];
        foreach ($hits as $hit) {
            if (is_array($hit) && isset($hit['id'])) {
                $workIds[] = (int) $hit['id'];
            }
        }

        return [
            'engine' => 'meilisearch',
            'fallback' => false,
            'fallbackReason' => null,
            'query' => $query,
            'limit' => $limit,
            'offset' => $offset,
            'total' => (int) ($body['estimatedTotalHits'] ?? count($workIds)),
            'hits' => $workIds,
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public function indexWork(array $document): void
    {
        try {
            $response = $this->httpClient()->post(
                "{$this->host}/indexes/{$this->indexName}/documents",
                [$document]
            );

            if (! $response->successful()) {
                Log::warning('Meilisearch document indexing failed.', [
                    'index' => $this->indexName,
                    'status' => $response->status(),
                    'work_id' => $document['id'] ?? null,
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('Meilisearch unreachable during document indexing.', [
                'index' => $this->indexName,
                'work_id' => $document['id'] ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function removeWork(string|int $workId): void
    {
        try {
            $response = $this->httpClient()->delete(
                "{$this->host}/indexes/{$this->indexName}/documents/{$workId}"
            );

            if (! $response->successful() && $response->status() !== 404) {
                Log::warning('Meilisearch document removal failed.', [
                    'index' => $this->indexName,
                    'status' => $response->status(),
                    'work_id' => $workId,
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('Meilisearch unreachable during document removal.', [
                'index' => $this->indexName,
                'work_id' => $workId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function httpClient(): PendingRequest
    {
        $client = Http::timeout($this->timeoutSeconds)
            ->acceptJson()
            ->asJson();

        if ($this->apiKey !== '') {
            $client = $client->withToken($this->apiKey);
        }

        return $client;
    }
}
