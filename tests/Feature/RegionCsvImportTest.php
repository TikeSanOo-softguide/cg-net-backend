<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Area;
use App\Models\Region;
use App\Models\State;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RegionCsvImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = 'state_name_en,state_name_my,state_name_zh,state_latitude,state_longitude,region_name_en,region_name_my,region_name_zh,region_latitude,region_longitude,area_name_en,area_name_my,area_name_zh,area_latitude,area_longitude';

    public function test_preview_and_import_both_reject_an_existing_area(): void
    {
        $admin = Admin::factory()->create();
        $state = State::create([
            'name_en' => 'Shan State',
            'name_my' => 'Shan State MY',
            'name_zh' => 'Shan State ZH',
            'latitude' => 21,
            'longitude' => 96,
        ]);
        $region = Region::create([
            'name_en' => 'Mongla',
            'name_my' => 'Mongla MY',
            'name_zh' => 'Mongla ZH',
            'state_id' => $state->id,
            'latitude' => 21,
            'longitude' => 96,
        ]);
        Area::create([
            'name_en' => 'Area Zone 051',
            'name_my' => 'Area Zone 051 MY',
            'name_zh' => 'Area Zone 051 ZH',
            'region_id' => $region->id,
            'latitude' => 21,
            'longitude' => 96,
        ]);
        $csv = self::HEADERS . "\n" . $this->row() . "\n";

        $this->actingAs($admin, 'web')
            ->postJson('/regions/validate-import', [
                'file' => UploadedFile::fake()->createWithContent('locations.csv', $csv),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.key', 'regions.import_errors.duplicate_area')
            ->assertJsonPath('error.replace.line', 1);

        $this->actingAs($admin, 'web')
            ->post('/regions/import', [
                'file' => UploadedFile::fake()->createWithContent('locations.csv', $csv),
            ])
            ->assertRedirect()
            ->assertSessionHas('import_error.key', 'regions.import_errors.duplicate_area');

        $this->assertDatabaseCount('areas', 1);
    }

    public function test_preview_rejects_an_area_repeated_in_the_csv_at_the_second_row(): void
    {
        $admin = Admin::factory()->create();
        $row = $this->row();

        $this->actingAs($admin, 'web')
            ->postJson('/regions/validate-import', [
                'file' => UploadedFile::fake()->createWithContent(
                    'locations.csv',
                    self::HEADERS . "\n" . $row . "\n" . $row . "\n",
                ),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.key', 'regions.import_errors.duplicate_area')
            ->assertJsonPath('error.replace.line', 2);

        $this->assertDatabaseCount('states', 0);
        $this->assertDatabaseCount('regions', 0);
        $this->assertDatabaseCount('areas', 0);
    }

    public function test_preview_and_import_reject_a_header_only_csv(): void
    {
        $admin = Admin::factory()->create();
        $csv = self::HEADERS . "\n";

        $this->actingAs($admin, 'web')
            ->postJson('/regions/validate-import', [
                'file' => UploadedFile::fake()->createWithContent('locations.csv', $csv),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.key', 'regions.import_errors.no_rows');

        $this->actingAs($admin, 'web')
            ->post('/regions/import', [
                'file' => UploadedFile::fake()->createWithContent('locations.csv', $csv),
            ])
            ->assertRedirect()
            ->assertSessionHas('import_error.key', 'regions.import_errors.no_rows');

        $this->assertDatabaseCount('states', 0);
        $this->assertDatabaseCount('regions', 0);
        $this->assertDatabaseCount('areas', 0);
    }

    public function test_preview_accepts_utf8_bom_and_required_header_markers(): void
    {
        $admin = Admin::factory()->create();
        $headers = implode(',', array_map(
            fn(string $header): string => $header . '*',
            explode(',', self::HEADERS),
        ));
        $csv = "\xEF\xBB\xBF" . $headers . "\n" . $this->row() . "\n";

        $this->actingAs($admin, 'web')
            ->postJson('/regions/validate-import', [
                'file' => UploadedFile::fake()->createWithContent('sample_regions.csv', $csv),
            ])
            ->assertOk()
            ->assertJsonPath('total_rows', 1)
            ->assertJsonPath('areas', 1);
    }

    public function test_import_rejects_duplicate_csv_names_without_persisting_rows(): void
    {
        $admin = Admin::factory()->create();
        $csv = implode("\n", [
            self::HEADERS,
            $this->row('First State', 'Shared State MY', 'First Region', 'First Area'),
            $this->row('Second State', 'Shared State MY', 'Second Region', 'Second Area'),
        ]);

        $this->actingAs($admin, 'web')
            ->post('/regions/import', [
                'file' => UploadedFile::fake()->createWithContent('locations.csv', $csv),
            ])
            ->assertRedirect()
            ->assertSessionHas('import_error.key', 'regions.import_errors.duplicate_name')
            ->assertSessionHas('import_error.replace.line', 2)
            ->assertSessionHas('import_error.replace.field', 'state_name_my');

        $this->assertDatabaseCount('states', 0);
        $this->assertDatabaseCount('regions', 0);
        $this->assertDatabaseCount('areas', 0);
    }

    public function test_preview_loads_existing_location_records_in_bounded_queries(): void
    {
        $admin = Admin::factory()->create();
        $state = State::create([
            'name_en' => 'Shan State',
            'name_my' => 'Shan State MY',
            'name_zh' => 'Shan State ZH',
            'latitude' => 21,
            'longitude' => 96,
        ]);
        Region::create([
            'name_en' => 'Mongla',
            'name_my' => 'Mongla MY',
            'name_zh' => 'Mongla ZH',
            'state_id' => $state->id,
            'latitude' => 21,
            'longitude' => 96,
        ]);
        $queryCounts = ['states' => 0, 'regions' => 0, 'areas' => 0];
        DB::listen(function (QueryExecuted $query) use (&$queryCounts): void {
            foreach (array_keys($queryCounts) as $table) {
                if (preg_match('/\bfrom\s+["`\[]?' . $table . '\b/i', $query->sql) === 1) {
                    $queryCounts[$table]++;
                }
            }
        });
        $rows = array_map(
            fn(int $index): string => $this->row(areaName: 'Area ' . $index),
            range(1, 5),
        );

        $this->actingAs($admin, 'web')
            ->postJson('/regions/validate-import', [
                'file' => UploadedFile::fake()->createWithContent(
                    'locations.csv',
                    implode("\n", [self::HEADERS, ...$rows]) . "\n",
                ),
            ])
            ->assertOk()
            ->assertJsonPath('total_rows', 5)
            ->assertJsonPath('areas', 5);

        $this->assertSame(['states' => 1, 'regions' => 1, 'areas' => 1], $queryCounts);
    }

    private function row(
        string $stateName = 'Shan State',
        string $stateNameMy = 'Shan State MY',
        string $regionName = 'Mongla',
        string $areaName = 'Area Zone 051',
    ): string {
        return implode(',', [
            $stateName,
            $stateNameMy,
            $stateName . ' ZH',
            '21',
            '96',
            $regionName,
            $regionName . ' MY',
            $regionName . ' ZH',
            '21',
            '96',
            $areaName,
            $areaName . ' MY',
            $areaName . ' ZH',
            '21',
            '96',
        ]);
    }
}
