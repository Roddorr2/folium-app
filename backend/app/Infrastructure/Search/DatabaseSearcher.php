<?php

declare(strict_types=1);

namespace App\Infrastructure\Search;

use App\Domain\Contracts\SearcherInterface;
use App\Models\Work;

/**
 * Relational typo-tolerant & accent-insensitive catalog searcher (RF4.1 / RNF4.3).
 *
 * Serves both as the default zero-dependency search driver and as the resilient
 * fallback adapter when an external search engine (Meilisearch) is unavailable.
 */
class DatabaseSearcher implements SearcherInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function search(string $query, array $filters = [], int $limit = 20, int $offset = 0): array
    {
        $trimmed = trim($query);

        $builder = Work::select(['id', 'title', 'abstract', 'dewey', 'nature', 'original_language'])
            ->with([
                'authors:id,name',
                'subjects:id,name',
                'expressions:id,work_id',
                'expressions.manifestations:id,expression_id,isbn',
            ]);

        if (! empty($filters['branch_id']) || ! empty($filters['status'])) {
            $branchId = isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null;
            $status = isset($filters['status']) && $filters['status'] !== '' ? (string) $filters['status'] : null;

            $builder->whereHas('expressions.manifestations.items', function ($iq) use ($branchId, $status) {
                if ($branchId !== null) {
                    $iq->where('current_branch_id', $branchId);
                }
                if ($status !== null) {
                    $iq->where('status', $status);
                }
            });
        }

        $candidates = $builder->get();

        if ($trimmed === '') {
            $allIds = $candidates->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            $paged = array_slice($allIds, max(0, $offset), max(1, $limit));

            return [
                'engine' => 'database',
                'fallback' => false,
                'fallbackReason' => null,
                'query' => $query,
                'limit' => $limit,
                'offset' => $offset,
                'total' => count($allIds),
                'hits' => $paged,
            ];
        }

        $normalizedQuery = $this->normalize($trimmed);
        $queryTokens = $this->tokenize($normalizedQuery);

        $scored = [];

        foreach ($candidates as $work) {
            $score = $this->scoreWork($work, $normalizedQuery, $queryTokens);
            if ($score > 0) {
                $scored[] = [
                    'id' => (int) $work->id,
                    'score' => $score,
                ];
            }
        }

        usort($scored, function (array $a, array $b): int {
            if ($b['score'] !== $a['score']) {
                return $b['score'] <=> $a['score'];
            }

            return $a['id'] <=> $b['id'];
        });

        $allIds = array_map(fn (array $row) => $row['id'], $scored);
        $paged = array_slice($allIds, max(0, $offset), max(1, $limit));

        return [
            'engine' => 'database',
            'fallback' => false,
            'fallbackReason' => null,
            'query' => $query,
            'limit' => $limit,
            'offset' => $offset,
            'total' => count($allIds),
            'hits' => $paged,
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public function indexWork(array $document): void
    {
        // Relational database is already the authoritative store.
    }

    public function removeWork(string|int $workId): void
    {
        // Relational database records are deleted directly.
    }

    /**
     * Compute relevance score for a Work against a normalized query & tokens.
     * Returns 0 if the Work does not match.
     *
     * @param  array<int, string>  $queryTokens
     */
    private function scoreWork(Work $work, string $normalizedQuery, array $queryTokens): int
    {
        $title = $this->normalize((string) ($work->title ?? ''));
        $abstract = $this->normalize((string) ($work->abstract ?? ''));
        $dewey = $this->normalize((string) ($work->dewey ?? ''));

        $authors = $work->authors->pluck('name')->map(fn ($n) => $this->normalize((string) $n))->implode(' ');
        $subjects = $work->subjects->pluck('name')->map(fn ($n) => $this->normalize((string) $n))->implode(' ');
        $isbns = $work->expressions
            ->flatMap(fn ($e) => $e->manifestations)
            ->pluck('isbn')
            ->filter()
            ->map(fn ($isbn) => $this->normalize((string) $isbn))
            ->implode(' ');

        $score = 0;

        // Strong boost for exact or full-phrase substring matches
        if ($title === $normalizedQuery) {
            $score += 100;
        } elseif ($normalizedQuery !== '' && str_contains($title, $normalizedQuery)) {
            $score += 60;
        }

        if ($normalizedQuery !== '' && $authors !== '' && str_contains($authors, $normalizedQuery)) {
            $score += 50;
        }
        if ($normalizedQuery !== '' && $subjects !== '' && str_contains($subjects, $normalizedQuery)) {
            $score += 40;
        }
        if ($normalizedQuery !== '' && $dewey !== '' && str_contains($dewey, $normalizedQuery)) {
            $score += 45;
        }
        if ($normalizedQuery !== '' && $isbns !== '' && str_contains($isbns, $normalizedQuery)) {
            $score += 55;
        }
        if ($normalizedQuery !== '' && $abstract !== '' && str_contains($abstract, $normalizedQuery)) {
            $score += 20;
        }

        if (empty($queryTokens)) {
            return $score;
        }

        // Token-level matching (exact, prefix, substring, and typo-tolerant Levenshtein)
        $fieldWeights = [
            ['tokens' => $this->tokenize($title), 'weight' => 15],
            ['tokens' => $this->tokenize($authors), 'weight' => 12],
            ['tokens' => $this->tokenize($subjects), 'weight' => 10],
            ['tokens' => $this->tokenize($dewey), 'weight' => 12],
            ['tokens' => $this->tokenize($isbns), 'weight' => 14],
            ['tokens' => $this->tokenize($abstract), 'weight' => 4],
        ];

        $matchedTokens = 0;
        $tokenScore = 0;

        foreach ($queryTokens as $qToken) {
            $bestForToken = 0;

            foreach ($fieldWeights as $field) {
                foreach ($field['tokens'] as $candidateToken) {
                    $matchQuality = $this->tokenMatchQuality($qToken, $candidateToken);
                    if ($matchQuality > 0) {
                        $bestForToken = max($bestForToken, (int) round($field['weight'] * $matchQuality));
                    }
                }
            }

            if ($bestForToken > 0) {
                $matchedTokens++;
                $tokenScore += $bestForToken;
            }
        }

        // Require all significant query tokens to match (or at least majority for multi-word queries >= 3 tokens)
        $requiredMatches = count($queryTokens) <= 2
            ? count($queryTokens)
            : (int) ceil(count($queryTokens) * 0.7);

        if ($matchedTokens >= $requiredMatches) {
            $score += $tokenScore;
        }

        return $score;
    }

    /**
     * Evaluate similarity between a single query token and a candidate token.
     * Returns 0.0 (no match) up to 1.0 (exact match).
     */
    private function tokenMatchQuality(string $qToken, string $candidate): float
    {
        if ($qToken === $candidate) {
            return 1.0;
        }

        $qLen = strlen($qToken);
        $cLen = strlen($candidate);

        if ($qLen >= 3 && str_starts_with($candidate, $qToken)) {
            return 0.85;
        }

        if ($qLen >= 4 && str_contains($candidate, $qToken)) {
            return 0.7;
        }

        // Typo tolerance via Levenshtein distance (RF4.1 / SRCH-01)
        if ($qLen < 4 || $cLen < 4) {
            return 0.0;
        }

        $maxDistance = $qLen >= 8 ? 2 : 1;
        if (abs($qLen - $cLen) > $maxDistance) {
            return 0.0;
        }

        $distance = levenshtein($qToken, $candidate);
        if ($distance <= $maxDistance) {
            return $distance === 1 ? 0.65 : 0.45;
        }

        return 0.0;
    }

    private function normalize(string $value): string
    {
        $lower = mb_strtolower(trim($value), 'UTF-8');

        $transliterated = strtr($lower, [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n', 'ç' => 'c',
        ]);

        return preg_replace('/[^a-z0-9.\-\s]+/', ' ', $transliterated) ?? $transliterated;
    }

    /**
     * @return array<int, string>
     */
    private function tokenize(string $normalized): array
    {
        $parts = preg_split('/\s+/', trim($normalized)) ?: [];

        return array_values(array_filter($parts, fn (string $token): bool => $token !== ''));
    }
}
