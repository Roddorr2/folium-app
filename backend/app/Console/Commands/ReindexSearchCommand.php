<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Work;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class ReindexSearchCommand extends Command
{
    protected $signature = 'search:reindex';

    protected $description = 'Configure and reindex all catalog works into Meilisearch';

    public function handle(): int
    {
        $host = rtrim((string) config('search.meilisearch.host', 'http://127.0.0.1:7700'), '/');
        $key = (string) config('search.meilisearch.key', '');
        $index = (string) config('search.meilisearch.index', 'works');

        $client = Http::timeout(10)->acceptJson()->asJson();
        if ($key !== '') {
            $client = $client->withToken($key);
        }

        // Ensure index exists with primaryKey=id
        $client->post("{$host}/indexes", [
            'uid' => $index,
            'primaryKey' => 'id',
        ]);

        // Configure searchable and filterable attributes
        $settingsRes = $client->patch("{$host}/indexes/{$index}/settings", [
            'searchableAttributes' => [
                'title',
                'authors',
                'subjects',
                'isbns',
                'dewey',
                'abstract',
            ],
            'filterableAttributes' => [
                'branch_ids',
                'statuses',
            ],
        ]);

        if (! $settingsRes->successful()) {
            $this->error("Failed to configure Meilisearch index settings: HTTP {$settingsRes->status()}");

            return self::FAILURE;
        }

        $works = Work::select(['id', 'title', 'abstract', 'dewey', 'nature', 'original_language'])
            ->with([
                'authors:id,name',
                'subjects:id,name',
                'expressions:id,work_id',
                'expressions.manifestations:id,expression_id,isbn',
                'expressions.manifestations.items:id,manifestation_id,current_branch_id,status',
            ])
            ->get();

        $documents = $works->map(function (Work $work): array {
            $isbns = [];
            $branchIds = [];
            $statuses = [];

            foreach ($work->expressions as $expression) {
                foreach ($expression->manifestations as $manifestation) {
                    if (! empty($manifestation->isbn)) {
                        $isbns[] = (string) $manifestation->isbn;
                    }
                    foreach ($manifestation->items as $item) {
                        if ($item->current_branch_id !== null) {
                            $branchIds[] = (int) $item->current_branch_id;
                        }
                        if (! empty($item->status)) {
                            $statuses[] = (string) $item->status;
                        }
                    }
                }
            }

            return [
                'id' => (int) $work->id,
                'title' => (string) $work->title,
                'abstract' => (string) ($work->abstract ?? ''),
                'dewey' => $work->dewey,
                'nature' => (string) ($work->nature ?? 'Obra Literaria'),
                'original_language' => (string) ($work->original_language ?? 'Español'),
                'authors' => $work->authors->pluck('name')->values()->all(),
                'subjects' => $work->subjects->pluck('name')->values()->all(),
                'isbns' => array_values(array_unique($isbns)),
                'branch_ids' => array_values(array_unique($branchIds)),
                'statuses' => array_values(array_unique($statuses)),
            ];
        })->values()->all();

        $indexRes = $client->post("{$host}/indexes/{$index}/documents", $documents);

        if (! $indexRes->successful()) {
            $this->error("Failed to index documents: HTTP {$indexRes->status()}");

            return self::FAILURE;
        }

        $this->info('Queued '.count($documents)." work(s) for indexing into Meilisearch index '{$index}'.");

        return self::SUCCESS;
    }
}
