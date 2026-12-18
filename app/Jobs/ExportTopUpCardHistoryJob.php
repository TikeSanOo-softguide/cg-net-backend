<?php

namespace App\Jobs;

use App\Exports\TopUpCardHistoryExport;
use App\Support\TopUpCardHistoryQuery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ExportTopUpCardHistoryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 540;

    /**
     * @param  array{search: string, status: string, amount: string, office: string, batch: string, from: string, to: string, sort: string, direction: string, remaining?: bool, return_to?: string}  $filters
     */
    public function __construct(
        public readonly string $exportId,
        public readonly int $userId,
        public readonly array $filters,
        public readonly bool $includePin,
        public readonly string $filename,
    ) {
        $this->onConnection('redis')->onQueue('reports');
    }

    public static function cacheKey(string $exportId): string
    {
        return 'top_up_card_history_export:'.$exportId;
    }

    public static function filePath(string $exportId): string
    {
        return 'exports/top-up-card-history/'.$exportId.'.csv';
    }

    private static function temporaryFilePath(string $exportId): string
    {
        return self::filePath($exportId).'.part';
    }

    public function handle(TopUpCardHistoryQuery $historyQuery): void
    {
        $cacheKey = self::cacheKey($this->exportId);
        $state = Cache::get($cacheKey);

        if (! is_array($state) || (int) ($state['user_id'] ?? 0) !== $this->userId) {
            throw new RuntimeException('Card history export state is missing or invalid.');
        }

        $export = new TopUpCardHistoryExport(
            $historyQuery->build($this->filters),
            $this->includePin,
        );
        $query = $export->query()->orderBy('id', $this->filters['direction']);
        $total = (clone $query)->count();
        $disk = Storage::disk('local');
        $temporaryPath = self::temporaryFilePath($this->exportId);
        $filePath = self::filePath($this->exportId);

        $disk->makeDirectory(dirname($temporaryPath));
        $stream = fopen($disk->path($temporaryPath), 'wb');

        if ($stream === false) {
            throw new RuntimeException('Unable to open the card history export file.');
        }

        $state = [
            ...$state,
            'status' => 'processing',
            'processed' => 0,
            'total' => $total,
        ];
        Cache::put($cacheKey, $state, now()->addDay());

        $processed = 0;

        try {
            if (fwrite($stream, "\xEF\xBB\xBF") === false ||
                fputcsv($stream, $export->headings(), ',', '"', '', "\r\n") === false) {
                throw new RuntimeException('Unable to write the card history export headings.');
            }

            $cursor = null;

            do {
                $page = (clone $query)->cursorPaginate(1000, ['*'], 'cursor', $cursor);
                $cards = $page->getCollection();

                foreach ($cards as $card) {
                    if (fputcsv($stream, $export->map($card), ',', '"', '', "\r\n") === false) {
                        throw new RuntimeException('Unable to write a card history export row.');
                    }
                }

                if ($cards->isEmpty()) {
                    break;
                }

                if (! fflush($stream)) {
                    throw new RuntimeException('Unable to flush the card history export file.');
                }

                $processed += $cards->count();
                $state['processed'] = $processed;
                Cache::put($cacheKey, $state, now()->addDay());
                $cursor = $page->nextCursor()?->encode();
            } while ($cursor !== null);
        } finally {
            fclose($stream);
        }

        if (! $disk->move($temporaryPath, $filePath)) {
            throw new RuntimeException('Unable to finalize the card history export file.');
        }

        Cache::put(
            $cacheKey,
            [
                ...$state,
                'status' => 'completed',
                'processed' => $processed,
                'total' => $total,
                'path' => $filePath,
                'filename' => $this->filename,
            ],
            now()->addDay(),
        );
    }

    public function failed(Throwable $exception): void
    {
        $disk = Storage::disk('local');
        $disk->delete(self::temporaryFilePath($this->exportId));
        $disk->delete(self::filePath($this->exportId));

        $state = Cache::get(self::cacheKey($this->exportId));
        if (is_array($state)) {
            Cache::put(
                self::cacheKey($this->exportId),
                [
                    ...$state,
                    'status' => 'failed',
                    'message' => 'top_up_cards.history_export_failed',
                ],
                now()->addDay(),
            );
        }

        Log::error('Top-up card history export job failed.', [
            'export_id' => $this->exportId,
            'user_id' => $this->userId,
            'exception' => $exception,
        ]);
    }
}
