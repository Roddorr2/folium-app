<?php

declare(strict_types=1);

namespace App\Infrastructure\Search;

use App\Domain\Contracts\SearcherInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Resilient search decorator implementing RNF4.3 / SRCH-01 graceful degradation:
 * executes queries against the primary adapter (e.g. Meilisearch) and transparently
 * falls back to DatabaseSearcher with observable metadata and warning logs on failure.
 */
class FallbackSearcher implements SearcherInterface
{
    public function __construct(
        private SearcherInterface $primary,
        private SearcherInterface $fallback,
        private bool $fallbackEnabled = true,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function search(string $query, array $filters = [], int $limit = 20, int $offset = 0): array
    {
        try {
            return $this->primary->search($query, $filters, $limit, $offset);
        } catch (Throwable $e) {
            Log::warning('Primary search engine unavailable.', [
                'primary' => $this->primary::class,
                'fallback_enabled' => $this->fallbackEnabled,
                'query' => $query,
                'error' => $e->getMessage(),
            ]);

            if (! $this->fallbackEnabled) {
                throw $e;
            }

            $result = $this->fallback->search($query, $filters, $limit, $offset);
            $result['engine'] = 'database_fallback';
            $result['fallback'] = true;
            $result['fallbackReason'] = 'primary_engine_unavailable';

            return $result;
        }
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public function indexWork(array $document): void
    {
        try {
            $this->primary->indexWork($document);
        } catch (Throwable $e) {
            Log::warning('Primary search engine failed during indexWork.', [
                'primary' => $this->primary::class,
                'work_id' => $document['id'] ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function removeWork(string|int $workId): void
    {
        try {
            $this->primary->removeWork($workId);
        } catch (Throwable $e) {
            Log::warning('Primary search engine failed during removeWork.', [
                'primary' => $this->primary::class,
                'work_id' => $workId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
