<?php

namespace Tests\Support;

use Carbon\Carbon;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Test-only CLI support: never registered as an HTTP endpoint. */
function cleanupMarketplaceSmoke(array $manifest): array
{
    $connection = DB::connection();
    if (! app()->environment('local', 'testing') ||
        ($connection->getDriverName() !== 'sqlite' && ! in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true))) {
        throw new RuntimeException('Smoke cleanup is restricted to local/testing and a local database.');
    }
    if (($manifest['check'] ?? false) === true) {
        $ids = DB::table('artworks')->whereNull('deleted_at')->whereNotExists(fn ($query) => $query->selectRaw('1')->from('artwork_sales')->whereColumn('artwork_sales.artwork_id', 'artworks.id'))
            ->orderBy('id')->pluck('id')->all();

        return ['database' => $connection->getDatabaseName(), 'ready' => true, 'catalogueIds' => $ids];
    }
    if (($manifest['database'] ?? null) !== $connection->getDatabaseName()) {
        throw new RuntimeException('The cleanup manifest does not match this database.');
    }
    $fixtures = $manifest['artworks'] ?? null;
    if (! is_array($fixtures) || count($fixtures) > 50) {
        throw new RuntimeException('An explicit list of at most 50 test fixtures is required.');
    }

    // Coordinate with Laravel web requests; do not overwrite a concurrent session update.
    $locks = [];
    try {
        if (config('session.driver') === 'database') {
            if ((config('session.connection') ?: config('database.default')) !== config('database.default')) {
                throw new RuntimeException('Cleanup requires sessions on the same database connection.');
            }
            foreach (DB::table(config('session.table', 'sessions'))->orderBy('id')->pluck('id') as $id) {
                $lock = Cache::store(config('session.block_store'))->lock('session:'.$id, 120);
                $lock->block(15);
                $locks[] = $lock;
            }
        }

        return DB::transaction(function () use ($fixtures, $manifest) {
            $artworks = [];
            $sales = [];
            foreach ($fixtures as $fixture) {
                $title = $fixture['title'] ?? '';
                if (! is_string($title) || ! preg_match('/^Marketplace smoke (\d{13})(?:-([a-f0-9-]{36}))?$/D', $title, $match) ||
                    (isset($match[2]) && ! Str::isUuid($match[2])) ||
                    (isset($fixture['id']) && ! Str::isUuid($fixture['id']))) {
                    throw new RuntimeException('Invalid smoke fixture identity; no records removed.');
                }
                $query = DB::table('artworks')->where('title', $title);
                if (isset($fixture['id'])) {
                    $query->where('id', $fixture['id']);
                }
                $matches = $query->lockForUpdate()->get();
                if ($matches->count() > 1) {
                    throw new RuntimeException('Ambiguous fixture; no records removed.');
                }
                if ($matches->isEmpty()) {
                    if (isset($fixture['id']) && DB::table('artworks')->where('id', $fixture['id'])->exists()) {
                        throw new RuntimeException('The fixture identity changed; no records removed.');
                    }

                    continue;
                } // Repeated cleanup is safe.
                $artwork = $matches->first();
                $seller = DB::table('users')->where('id', $artwork->user_id)->first();
                if ($seller?->username !== 'portal-demo-one' || $seller->role !== 'student' ||
                    $artwork->description !== 'Local end-to-end test listing.' || $artwork->category !== 'Print' ||
                    (int) $artwork->price_minor !== 12345 || $artwork->image_path !== null ||
                    ! preg_match('~^https?://(?:127\.0\.0\.1|localhost|\[::1\])(?::\d{1,5})?/artworks/ocean-waves\.svg$~D', $artwork->image_url ?? '') ||
                    abs(Carbon::parse($artwork->created_at)->getTimestampMs() - (int) $match[1]) > 120000) {
                    throw new RuntimeException('A fixture was changed or is not a confirmed smoke record; no records removed.');
                }
                $linked = DB::table('artwork_sales')->where('artwork_id', $artwork->id)->lockForUpdate()->get();
                foreach ($linked as $sale) {
                    if ($sale->artwork_title !== $title || (int) $sale->price_minor !== 12345 ||
                        $sale->user_id !== $artwork->user_id || $sale->paid_on !== null) {
                        throw new RuntimeException('A related sale may be legitimate or paid; no records removed.');
                    }
                    $sales[$sale->id] = (array) $sale;
                }
                $artworks[$artwork->id] = (array) $artwork;
            }
            if (($manifest['requireFixtureExists'] ?? false) && ! ($manifest['cleaned'] ?? false) && count($artworks) !== count($fixtures)) {
                throw new RuntimeException('A created fixture is missing from this database. Check CLI/server configuration; no records removed.');
            }

            $sessions = [];
            $updates = [];
            if (config('session.driver') === 'database' && $artworks) {
                foreach (DB::table(config('session.table', 'sessions'))->lockForUpdate()->get() as $row) {
                    $raw = base64_decode($row->payload, true);
                    if ($raw === false) {
                        throw new RuntimeException('Invalid session encoding; cleanup stopped safely.');
                    }
                    if (config('session.encrypt')) {
                        $raw = app('encrypter')->decrypt($raw);
                    }
                    $json = config('session.serialization', 'php') === 'json';
                    $data = $json ? json_decode($raw, true, flags: JSON_THROW_ON_ERROR) : unserialize($raw, ['allowed_classes' => false]);
                    if (! is_array($data)) {
                        continue;
                    }
                    $changed = false;
                    if (isset($data['marketplace.cart.v1']) && is_array($data['marketplace.cart.v1'])) {
                        $old = $data['marketplace.cart.v1'];
                        $data['marketplace.cart.v1'] = array_values(array_filter($old, fn ($id) => ! is_string($id) || ! isset($artworks[$id])));
                        $changed = $old !== $data['marketplace.cart.v1'];
                    }
                    foreach ($data['marketplace.receipts.v1'] ?? [] as $key => $receipt) {
                        $ids = is_array($receipt) && is_array($receipt['saleIds'] ?? null) ? $receipt['saleIds'] : [];
                        if (! array_intersect($ids, array_keys($sales))) {
                            continue;
                        }
                        if (array_diff($ids, array_keys($sales))) {
                            throw new RuntimeException('A receipt contains non-test sales; cleanup stopped safely.');
                        }
                        unset($data['marketplace.receipts.v1'][$key]);
                        $changed = true;
                    }
                    if (! $changed) {
                        continue;
                    }
                    $containsObject = function ($value) use (&$containsObject): bool {
                        if (is_object($value)) {
                            return true;
                        }
                        foreach (is_array($value) ? $value : [] as $item) {
                            if ($containsObject($item)) {
                                return true;
                            }
                        }

                        return false;
                    };
                    if ($containsObject($data)) {
                        throw new RuntimeException('A matching session has unsupported objects; cleanup stopped safely.');
                    }
                    $encoded = $json ? json_encode($data, JSON_THROW_ON_ERROR) : serialize($data);
                    if (config('session.encrypt')) {
                        $encoded = app('encrypter')->encrypt($encoded);
                    }
                    $sessions[] = (array) $row;
                    $updates[$row->id] = base64_encode($encoded);
                }
            }
            $backup = null;
            if ($artworks || $sessions) {
                $directory = storage_path('app/private/local-setup');
                if (! is_dir($directory)) {
                    mkdir($directory, 0700, true);
                }
                $backup = $directory.'/smoke-cleanup-'.Str::uuid().'.json';
                $snapshot = ['database' => DB::connection()->getDatabaseName(), 'artworks' => array_values($artworks), 'sales' => array_values($sales), 'sessions' => $sessions];
                if (file_put_contents($backup, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX) === false) {
                    throw new RuntimeException('Could not create a recovery backup; no records removed.');
                }
            }
            // Deliberately no user/invoice/payment/file deletion and no counter resets.
            DB::table('artwork_sales')->whereIn('id', array_keys($sales))->delete();
            DB::table('artworks')->whereIn('id', array_keys($artworks))->delete();
            foreach ($updates as $id => $payload) {
                // Preserve auth attributes, user_id, IP, user agent and session lifetime.
                DB::table(config('session.table', 'sessions'))->where('id', $id)->update(['payload' => $payload]);
            }

            return ['artworksRemoved' => count($artworks), 'salesRemoved' => count($sales), 'sessionsPruned' => count($updates), 'backup' => $backup];
        });
    } finally {
        foreach (array_reverse($locks) as $lock) {
            $lock->release();
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require __DIR__.'/../../vendor/autoload.php';
    $app = require __DIR__.'/../../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    try {
        $manifest = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($manifest)) {
            throw new RuntimeException('Expected a JSON manifest.');
        }
        echo json_encode(cleanupMarketplaceSmoke($manifest), JSON_THROW_ON_ERROR).PHP_EOL;
    } catch (Throwable $error) {
        report($error);
        fwrite(STDERR, 'Smoke cleanup failed safely. Inspect the local backend log; retain the fixture manifest for retry.'.PHP_EOL);
        exit(1);
    }
}
