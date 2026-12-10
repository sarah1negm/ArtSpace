<?php

namespace Tests\Feature;

use App\Models\Artwork;
use App\Models\ArtworkSale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

use function Tests\Support\cleanupMarketplaceSmoke;

require_once __DIR__.'/../Support/cleanup-marketplace-smoke.php';

class MarketplaceSmokeCleanupTest extends TestCase
{
    use RefreshDatabase;

    private array $backups = [];

    protected function tearDown(): void
    {
        foreach ($this->backups as $file) {
            if ($file && is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    private function fixture(): Artwork
    {
        $seller = User::factory()->create(['username' => 'portal-demo-one', 'role' => 'student']);

        return Artwork::create(['user_id' => $seller->id,
            'title' => 'Marketplace smoke '.now()->getTimestampMs().'-'.Str::uuid(),
            'description' => 'Local end-to-end test listing.', 'category' => 'Print',
            'price_minor' => 12345, 'image_url' => 'http://127.0.0.1:4200/artworks/ocean-waves.svg']);
    }

    private function clean(Artwork $artwork, bool $includeId = true): array
    {
        $fixture = ['title' => $artwork->title];
        if ($includeId) {
            $fixture['id'] = $artwork->id;
        }
        $result = cleanupMarketplaceSmoke(['database' => DB::connection()->getDatabaseName(), 'artworks' => [$fixture]]);
        $this->backups[] = $result['backup'];

        return $result;
    }

    public function test_unsold_fixture_is_backed_up_and_removed_without_touching_original_artwork_or_accounts(): void
    {
        $fixture = $this->fixture();
        $original = Artwork::create(['user_id' => $fixture->user_id, 'title' => 'Ocean Waves',
            'description' => 'Original artwork', 'category' => 'Print', 'price_minor' => 20000,
            'image_url' => '/artworks/ocean-waves.svg']);
        $before = $original->fresh()->getAttributes();
        $result = $this->clean($fixture);
        $this->assertSame(1, $result['artworksRemoved']);
        $this->assertFileExists($result['backup']);
        $backup = json_decode(file_get_contents($result['backup']), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($fixture->id, $backup['artworks'][0]['id']);
        $this->assertDatabaseMissing('artworks', ['id' => $fixture->id]);
        $this->assertSame($before, $original->fresh()->getAttributes());
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_payments', 0);
        $again = $this->clean($fixture);
        $this->assertSame(0, $again['artworksRemoved']);
        $this->assertNull($again['backup']);
    }

    public static function sessionFormats(): array
    {
        return [['php', false], ['json', false], ['php', true], ['json', true]];
    }

    #[DataProvider('sessionFormats')]
    public function test_sold_fixture_cleanup_preserves_other_sales_cart_items_auth_and_session_metadata(string $format, bool $encrypted): void
    {
        config(['session.driver' => 'database', 'session.serialization' => $format, 'session.encrypt' => $encrypted]);
        $fixture = $this->fixture();
        $original = Artwork::create(['user_id' => $fixture->user_id, 'title' => 'Ocean Waves',
            'description' => 'Original', 'category' => 'Print', 'price_minor' => 20000,
            'image_url' => '/artworks/ocean-waves.svg']);
        $sale = ArtworkSale::create(['user_id' => $fixture->user_id, 'artwork_id' => $fixture->id,
            'artwork_title' => $fixture->title, 'price_minor' => 12345, 'sold_on' => today()]);
        $other = ArtworkSale::create(['user_id' => $original->user_id, 'artwork_id' => $original->id,
            'artwork_title' => 'Ocean Waves', 'price_minor' => 20000, 'sold_on' => today(), 'paid_on' => today()]);
        $otherBefore = $other->fresh()->getAttributes();
        $data = ['login_web_example' => 42, '_token' => 'keep-csrf-token', '_flash' => ['new' => ['message'], 'old' => []],
            'message' => 'Keep my feedback', 'marketplace.cart.v1' => [$fixture->id, $original->id],
            'marketplace.receipts.v1' => ['test' => ['saleIds' => [(string) $sale->id]], 'legitimate' => ['saleIds' => [(string) $other->id]]]];
        $raw = $format === 'json' ? json_encode($data) : serialize($data);
        if ($encrypted) {
            $raw = app('encrypter')->encrypt($raw);
        }
        $row = ['id' => Str::random(40), 'user_id' => $fixture->user_id, 'ip_address' => '127.0.0.1',
            'user_agent' => 'Existing browser', 'last_activity' => time() - 60, 'payload' => base64_encode($raw)];
        DB::table('sessions')->insert($row);
        $result = $this->clean($fixture);
        $this->assertSame(1, $result['salesRemoved']);
        $this->assertSame(1, $result['sessionsPruned']);
        $stored = (array) DB::table('sessions')->where('id', $row['id'])->first();
        $raw = base64_decode($stored['payload']);
        if ($encrypted) {
            $raw = app('encrypter')->decrypt($raw);
        }
        $restored = $format === 'json' ? json_decode($raw, true) : unserialize($raw);
        $data['marketplace.cart.v1'] = [$original->id];
        unset($data['marketplace.receipts.v1']['test']);
        $this->assertSame($data, $restored);
        unset($row['payload'], $stored['payload']);
        $this->assertSame($row, $stored);
        $this->assertSame($otherBefore, $other->fresh()->getAttributes());
        $this->assertDatabaseMissing('artwork_sales', ['id' => $sale->id]);
    }

    public function test_only_an_exact_title_is_needed_when_the_create_response_was_lost(): void
    {
        $fixture = $this->fixture();
        $this->assertSame(1, $this->clean($fixture, false)['artworksRemoved']);
    }

    public function test_changed_artwork_is_not_removed_even_if_its_title_matches(): void
    {
        $fixture = $this->fixture();
        $fixture->update(['description' => 'A real student edited this listing.']);
        try {
            $this->clean($fixture);
            $this->fail('Must refuse changed data.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('not a confirmed smoke record', $error->getMessage());
        }
        $this->assertDatabaseHas('artworks', ['id' => $fixture->id]);
    }

    public function test_paid_sales_are_preserved(): void
    {
        $fixture = $this->fixture();
        $sale = ArtworkSale::create(['user_id' => $fixture->user_id, 'artwork_id' => $fixture->id,
            'artwork_title' => $fixture->title, 'price_minor' => 12345, 'sold_on' => today(), 'paid_on' => today()]);
        try {
            $this->clean($fixture);
            $this->fail('Must preserve paid sales.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('legitimate or paid', $error->getMessage());
        }
        $this->assertDatabaseHas('artwork_sales', ['id' => $sale->id]);
        $this->assertDatabaseHas('artworks', ['id' => $fixture->id]);
    }

    public function test_a_wrong_database_or_production_environment_is_rejected(): void
    {
        try {
            cleanupMarketplaceSmoke(['database' => 'wrong', 'artworks' => []]);
            $this->fail('Must reject wrong database.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('does not match', $error->getMessage());
        }
        $this->app->instance('env', 'production');
        try {
            cleanupMarketplaceSmoke(['check' => true]);
            $this->fail('Must reject production.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('restricted', $error->getMessage());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_renamed_records_and_missing_created_fixtures_are_not_silently_marked_clean(): void
    {
        $fixture = $this->fixture();
        $identity = ['id' => $fixture->id, 'title' => $fixture->title];
        $fixture->update(['title' => 'Student saved artwork']);
        $manifest = ['database' => DB::connection()->getDatabaseName(), 'artworks' => [$identity], 'requireFixtureExists' => true];
        try {
            cleanupMarketplaceSmoke($manifest);
            $this->fail('Must preserve renamed artwork.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('identity changed', $error->getMessage());
        }
        $this->assertDatabaseHas('artworks', ['id' => $fixture->id, 'title' => 'Student saved artwork']);
        $manifest['artworks'][0]['id'] = Str::uuid()->toString();
        try {
            cleanupMarketplaceSmoke($manifest);
            $this->fail('Must detect a missing created fixture.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('missing from this database', $error->getMessage());
        }
    }

    public function test_mixed_financial_receipts_are_preserved_without_partial_cleanup(): void
    {
        config(['session.driver' => 'database']);
        $fixture = $this->fixture();
        $original = Artwork::create(['user_id' => $fixture->user_id, 'title' => 'Ocean Waves',
            'description' => 'Original', 'category' => 'Print', 'price_minor' => 20000, 'image_url' => '/artworks/ocean-waves.svg']);
        $sale = ArtworkSale::create(['user_id' => $fixture->user_id, 'artwork_id' => $fixture->id,
            'artwork_title' => $fixture->title, 'price_minor' => 12345, 'sold_on' => today()]);
        $other = ArtworkSale::create(['user_id' => $original->user_id, 'artwork_id' => $original->id,
            'artwork_title' => 'Ocean Waves', 'price_minor' => 20000, 'sold_on' => today()]);
        $payload = base64_encode(serialize(['marketplace.receipts.v1' => [
            'mixed' => ['saleIds' => [(string) $sale->id, (string) $other->id]],
        ]]));
        DB::table('sessions')->insert(['id' => Str::random(40), 'payload' => $payload, 'last_activity' => time()]);
        try {
            $this->clean($fixture);
            $this->fail('Must preserve mixed receipts.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('non-test sales', $error->getMessage());
        }
        $this->assertDatabaseCount('artwork_sales', 2);
        $this->assertDatabaseCount('artworks', 2);
        $this->assertDatabaseHas('sessions', ['payload' => $payload]);
    }
}
