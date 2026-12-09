<?php

namespace App\Http\Controllers\Region;

use App\Enums\ActivityLogEvent;

use App\Enums\ActivityLogName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Region\StoreAreaRequest;
use App\Http\Requests\Region\StoreRegionRequest;
use App\Http\Requests\Region\StoreStateRequest;
use App\Http\Requests\Region\UpdateAreaRequest;
use App\Http\Requests\Region\UpdateRegionRequest;
use App\Http\Requests\Region\UpdateStateRequest;
use App\Models\Area;
use App\Models\Region;
use App\Models\State;
use App\Support\Csv;
use App\Support\CsvImportException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class RegionManagementController extends Controller
{
    private const IMPORT_HEADERS = [
        'state_name_en*',
        'state_name_my*',
        'state_name_zh*',
        'state_latitude*',
        'state_longitude*',
        'region_name_en*',
        'region_name_my*',
        'region_name_zh*',
        'region_latitude*',
        'region_longitude*',
        'area_name_en*',
        'area_name_my*',
        'area_name_zh*',
        'area_latitude*',
        'area_longitude*',
    ];

    /**
     * Display the region management page.
     */
    public function index(Request $request): Response
    {
        $stateSearch = trim($request->string('state_search')->toString());
        $states = State::query()
            ->when($stateSearch !== '', function ($query) use ($stateSearch) {
                $query->where(function ($query) use ($stateSearch) {
                    $query
                        ->whereLike('name_en', '%' . $stateSearch . '%')
                        ->orWhereLike('name_zh', '%' . $stateSearch . '%')
                        ->orWhereLike('name_my', '%' . $stateSearch . '%');
                });
            })
            ->paginate(15, ['*'], 'state_page')
            ->withQueryString();

        $regionSearch = trim($request->string('region_search')->toString());

        $regions = Region::query()
            ->with('state:id,name_en,name_zh,name_my')
            ->when($regionSearch !== '', function ($query) use ($regionSearch) {
                $query->where(function ($query) use ($regionSearch) {
                    $query
                        // Region name
                        ->whereLike('name_en', '%' . $regionSearch . '%')
                        ->orWhereLike('name_zh', '%' . $regionSearch . '%')
                        ->orWhereLike('name_my', '%' . $regionSearch . '%')

                        // State name
                        ->orWhereHas('state', function ($query) use ($regionSearch) {
                            $query
                                ->whereLike('name_en', '%' . $regionSearch . '%')
                                ->orWhereLike('name_zh', '%' . $regionSearch . '%')
                                ->orWhereLike('name_my', '%' . $regionSearch . '%');
                        });
                });
            })
            ->paginate(15, ['*'], 'region_page')
            ->withQueryString();

        $formStates = State::query()
            ->orderBy('name_en')
            ->get(['id', 'name_en', 'name_zh', 'name_my', 'latitude', 'longitude', 'created_at'])
            ->map(fn(State $state) => [
                'id' => $state->id,
                'name_en' => $state->name_en,
                'name_zh' => $state->name_zh,
                'name_my' => $state->name_my,
                'latitude' => $state->latitude,
                'longitude' => $state->longitude,
                'created_at' => $state->created_at?->toDateString(),
            ])
            ->values();

        $formRegions = Region::query()
            ->with('state:id,name_en,name_zh,name_my')
            ->orderBy('name_en')
            ->get(['id', 'name_en', 'name_zh', 'name_my', 'state_id', 'latitude', 'longitude', 'created_at'])
            ->map(fn(Region $region) => [
                'id' => $region->id,
                'name_en' => $region->name_en,
                'name_zh' => $region->name_zh,
                'name_my' => $region->name_my,
                'state_id' => $region->state_id,
                'latitude' => $region->latitude,
                'longitude' => $region->longitude,
                'state_name_en' => $region->state?->name_en,
                'state_name_zh' => $region->state?->name_zh,
                'state_name_my' => $region->state?->name_my,
                'created_at' => $region->created_at?->toDateString(),
            ])
            ->values();

        $areaSearch = trim($request->string('area_search')->toString());
        $areas = Area::query()
            ->with(['region:id,name_en,name_zh,name_my,state_id', 'region.state:id,name_en,name_zh,name_my'])
            ->when($areaSearch !== '', function ($query) use ($areaSearch) {
                $query->where(function ($query) use ($areaSearch) {
                    $query
                        ->whereLike('name_en', '%' . $areaSearch . '%')
                        ->orWhereLike('name_zh', '%' . $areaSearch . '%')
                        ->orWhereLike('name_my', '%' . $areaSearch . '%')

                        ->orWhereHas('region', function ($query) use ($areaSearch) {
                            $query
                                ->whereLike('name_en', '%' . $areaSearch . '%')
                                ->orWhereLike('name_zh', '%' . $areaSearch . '%')
                                ->orWhereLike('name_my', '%' . $areaSearch . '%')

                                ->orWhereHas('state', function ($query) use ($areaSearch) {
                                    $query
                                        ->whereLike('name_en', '%' . $areaSearch . '%')
                                        ->orWhereLike('name_zh', '%' . $areaSearch . '%')
                                        ->orWhereLike('name_my', '%' . $areaSearch . '%');
                                });
                        });
                });
            })
            ->orderBy('areas.id')
            ->paginate(15, ['*'], 'area_page')
            ->withQueryString();

        return Inertia::render('Region/Index', [
            'states' => $states->through(
                fn(State $state) => [
                    'id' => $state->id,
                    'name_en' => $state->name_en,
                    'name_zh' => $state->name_zh,
                    'name_my' => $state->name_my,
                    'latitude' => $state->latitude,
                    'longitude' => $state->longitude,
                    'created_at' => $state->created_at?->toDateString(),
                ],
            ),
            'stateFilters' => [
                'search' => $stateSearch,
            ],
            'formStates' => $formStates,
            'formRegions' => $formRegions,

            'regions' => $regions->through(
                fn(Region $region) => [
                    'id' => $region->id,
                    'name_en' => $region->name_en,
                    'name_zh' => $region->name_zh,
                    'name_my' => $region->name_my,
                    'state_id' => $region->state_id,
                    'latitude' => $region->latitude,
                    'longitude' => $region->longitude,
                    'state_name_en' => $region->state?->name_en,
                    'state_name_zh' => $region->state?->name_zh,
                    'state_name_my' => $region->state?->name_my,
                    'created_at' => $region->created_at?->toDateString(),
                ],
            ),
            'regionFilters' => [
                'search' => $regionSearch,
            ],

            'areas' => $areas->through(
                fn(Area $area) => [
                    'id' => $area->id,
                    'name_en' => $area->name_en,
                    'name_zh' => $area->name_zh,
                    'name_my' => $area->name_my,
                    'region_id' => $area->region_id,
                    'latitude' => $area->latitude,
                    'longitude' => $area->longitude,
                    'state_id' => $area->region?->state_id,
                    'region_name_en' => $area->region?->name_en,
                    'region_name_zh' => $area->region?->name_zh,
                    'region_name_my' => $area->region?->name_my,
                    'state_name_en' => $area->region?->state?->name_en,
                    'state_name_zh' => $area->region?->state?->name_zh,
                    'state_name_my' => $area->region?->state?->name_my,
                    'created_at' => $area->created_at?->toDateString(),
                ],
            ),
            'areaFilters' => [
                'search' => $areaSearch,
            ],
        ]);
    }

    public function validateImport(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:csv', 'max:30000'],
        ]);

        try {
            return response()->json($this->previewImport($request->file('file')));
        } catch (CsvImportException $exception) {
            return response()->json(
                ['error' => ['key' => $exception->translationKey, 'replace' => $exception->replace]],
                422,
            );
        }
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:csv', 'max:30000'],
        ]);

        try {
            $counts = DB::transaction(fn(): array => $this->importFile($request->file('file')));
        } catch (CsvImportException $exception) {
            return back()->with('import_error', [
                'key' => $exception->translationKey,
                'replace' => $exception->replace,
            ]);
        }

        activity(ActivityLogName::State->value)
            ->causedBy($request->user())
            ->event(ActivityLogEvent::Created->value)
            ->withProperties($counts)
            ->log('region_hierarchy_imported');

        return redirect()
            ->route('regions.index')
            ->with('success', 'regions.import_success')
            ->with('imported_count', $counts);
    }

    /**
     * @return array{
     *   total_rows:int,states:int,regions:int,areas:int,
     *   rows:list<array{
     *     state:array{name_en:string,name_my:string,name_zh:string,latitude:string,longitude:string},
     *     region:array{name_en:string,name_my:string,name_zh:string,latitude:string,longitude:string},
     *     area:array{name_en:string,name_my:string,name_zh:string,latitude:string,longitude:string}
     *   }>
     * }
     */
    private function previewImport(UploadedFile $file): array
    {
        $rows = Csv::import($file, self::IMPORT_HEADERS);
        if ($rows === []) {
            throw new CsvImportException('regions.import_errors.no_rows');
        }

        $cache = $this->loadImportCache($rows);
        $stateKeys = [];
        $regionKeys = [];
        $areaKeys = [];
        $seenNames = ['state' => [], 'region' => [], 'area' => []];
        $seenUniqueNames = [];
        $seenAreaKeys = [];
        $previewRows = [];

        foreach ($rows as $lineIndex => $row) {
            $line = $lineIndex + 1;
            $values = $this->importRowValues($row);
            $stateKey = $values['state_name_en'];
            $regionKey = $stateKey . "\0" . $values['region_name_en'];
            $areaKey = $regionKey . "\0" . $values['area_name_en'];
            $entityValues = [
                'state' => $this->importEntityValues($values, 'state'),
                'region' => $this->importEntityValues($values, 'region'),
                'area' => $this->importEntityValues($values, 'area'),
            ];

            foreach (
                [
                    'state' => [
                        $stateKey,
                        $values['state_name_en'],
                        $values['state_name_my'],
                        $values['state_name_zh'],
                    ],
                    'region' => [
                        $regionKey,
                        $values['region_name_en'],
                        $values['region_name_my'],
                        $values['region_name_zh'],
                    ],
                    'area' => [$areaKey, $values['area_name_en'], $values['area_name_my'], $values['area_name_zh']],
                ]
                as $type => [$key, $nameEn, $nameMy, $nameZh]
            ) {
                $names = [$nameEn, $nameMy, $nameZh];
                if (isset($seenNames[$type][$key]) && $seenNames[$type][$key] !== $names) {
                    throw new CsvImportException('regions.import_errors.name_mismatch', [
                        'type' => $type,
                        'name' => $nameEn,
                        'line' => $line,
                    ]);
                }
                $seenNames[$type][$key] = $names;
            }

            $this->ensureCsvNamesAreUnique($seenUniqueNames, 'state', '', $stateKey, $entityValues['state'], $line);
            $this->ensureCsvNamesAreUnique($seenUniqueNames, 'region', $stateKey, $regionKey, $entityValues['region'], $line);
            $this->ensureCsvNamesAreUnique($seenUniqueNames, 'area', $regionKey, $areaKey, $entityValues['area'], $line);

            $existingState = $cache['states_by_name_en'][$values['state_name_en']] ?? null;
            $this->validateImportEntity(
                $entityValues['state'],
                $this->stateImportRules(),
                'state',
                $line,
            );
            $this->ensureImportNamesAreUnique(
                'state',
                '',
                $entityValues['state'],
                $existingState,
                $cache['state_name_owners'],
                $line,
            );
            if ($existingState !== null) {
                $this->ensureExistingNamesMatch(
                    'state',
                    $line,
                    $values['state_name_en'],
                    $values['state_name_my'],
                    $values['state_name_zh'],
                    $existingState->name_my,
                    $existingState->name_zh,
                );
            }

            $existingRegion = $existingState !== null
                ? ($cache['regions_by_parent_and_name_en'][$existingState->id . "\0" . $values['region_name_en']] ?? null)
                : null;
            $this->validateImportEntity(
                $entityValues['region'],
                $this->regionImportRules(),
                'region',
                $line,
            );
            $this->ensureImportNamesAreUnique(
                'region',
                $existingState === null ? 'new:' . $stateKey : (string) $existingState->id,
                $entityValues['region'],
                $existingRegion,
                $cache['region_name_owners'],
                $line,
            );
            if ($existingRegion !== null) {
                $this->ensureExistingNamesMatch(
                    'region',
                    $line,
                    $values['region_name_en'],
                    $values['region_name_my'],
                    $values['region_name_zh'],
                    $existingRegion->name_my,
                    $existingRegion->name_zh,
                );
            }

            $existingArea = $existingRegion !== null
                ? ($cache['areas_by_parent_and_name_en'][$existingRegion->id . "\0" . $values['area_name_en']] ?? null)
                : null;
            $this->validateImportEntity(
                $entityValues['area'],
                $this->areaImportRules(),
                'area',
                $line,
            );
            $this->ensureImportNamesAreUnique(
                'area',
                $existingRegion === null ? 'new:' . $regionKey : (string) $existingRegion->id,
                $entityValues['area'],
                $existingArea,
                $cache['area_name_owners'],
                $line,
            );
            if ($existingArea !== null) {
                $this->ensureExistingNamesMatch(
                    'area',
                    $line,
                    $values['area_name_en'],
                    $values['area_name_my'],
                    $values['area_name_zh'],
                    $existingArea->name_my,
                    $existingArea->name_zh,
                );
                throw new CsvImportException('regions.import_errors.duplicate_area', [
                    'name' => $values['area_name_en'],
                    'line' => $line,
                ]);
            }

            if (isset($seenAreaKeys[$areaKey])) {
                throw new CsvImportException('regions.import_errors.duplicate_area', [
                    'name' => $values['area_name_en'],
                    'line' => $line,
                ]);
            }
            $seenAreaKeys[$areaKey] = true;

            $previewRows[] = [
                'state' => $entityValues['state'],
                'region' => $entityValues['region'],
                'area' => $entityValues['area'],
            ];

            $stateKeys[$stateKey] = true;
            $regionKeys[$regionKey] = true;
            $areaKeys[$areaKey] = true;
        }

        $newStates = 0;
        $newRegions = 0;
        $newAreas = 0;
        foreach (array_keys($stateKeys) as $name) {
            if (!isset($cache['states_by_name_en'][$name])) {
                $newStates++;
            }
        }
        foreach (array_keys($regionKeys) as $key) {
            [$stateName, $regionName] = explode("\0", $key);
            $state = $cache['states_by_name_en'][$stateName] ?? null;
            if (
                $state !== null &&
                !isset($cache['regions_by_parent_and_name_en'][$state->id . "\0" . $regionName])
            ) {
                $newRegions++;
            } elseif ($state === null) {
                $newRegions++;
            }
        }
        foreach (array_keys($areaKeys) as $key) {
            [$stateName, $regionName, $areaName] = explode("\0", $key);
            $state = $cache['states_by_name_en'][$stateName] ?? null;
            $region = $state !== null
                ? ($cache['regions_by_parent_and_name_en'][$state->id . "\0" . $regionName] ?? null)
                : null;
            if (
                $region !== null &&
                !isset($cache['areas_by_parent_and_name_en'][$region->id . "\0" . $areaName])
            ) {
                $newAreas++;
            } elseif ($region === null) {
                $newAreas++;
            }
        }

        return [
            'total_rows' => count($rows),
            'states' => $newStates,
            'regions' => $newRegions,
            'areas' => $newAreas,
            'rows' => $previewRows,
        ];
    }

    /**
     * @return array{states:int,regions:int,areas:int}
     */
    private function importFile(UploadedFile $file): array
    {
        $rows = Csv::import($file, self::IMPORT_HEADERS);
        if ($rows === []) {
            throw new CsvImportException('regions.import_errors.no_rows');
        }

        $cache = $this->loadImportCache($rows);
        $createdStates = 0;
        $createdRegions = 0;
        $createdAreas = 0;
        $seenUniqueNames = [];
        $seenAreaKeys = [];

        foreach ($rows as $lineIndex => $row) {
            $line = $lineIndex + 1;
            $values = $this->importRowValues($row);
            $stateKey = $values['state_name_en'];
            $regionKey = $stateKey . "\0" . $values['region_name_en'];
            $areaKey = $regionKey . "\0" . $values['area_name_en'];
            $stateValues = $this->importEntityValues($values, 'state');
            $regionValues = $this->importEntityValues($values, 'region');
            $areaValues = $this->importEntityValues($values, 'area');

            $this->ensureCsvNamesAreUnique($seenUniqueNames, 'state', '', $stateKey, $stateValues, $line);
            $this->ensureCsvNamesAreUnique($seenUniqueNames, 'region', $stateKey, $regionKey, $regionValues, $line);
            $this->ensureCsvNamesAreUnique($seenUniqueNames, 'area', $regionKey, $areaKey, $areaValues, $line);

            $state = $cache['states_by_name_en'][$values['state_name_en']] ?? null;
            $this->validateImportEntity($stateValues, $this->stateImportRules(), 'state', $line);
            $this->ensureImportNamesAreUnique(
                'state',
                '',
                $stateValues,
                $state,
                $cache['state_name_owners'],
                $line,
            );
            if ($state === null) {
                $state = State::create([
                    'name_en' => $values['state_name_en'],
                    'name_my' => $values['state_name_my'],
                    'name_zh' => $values['state_name_zh'],
                    'latitude' => $values['state_latitude'],
                    'longitude' => $values['state_longitude'],
                ]);
                $cache['states_by_name_en'][$values['state_name_en']] = $state;
                $this->addImportNameOwner($cache['state_name_owners'], '', $state);
                $createdStates++;
            } else {
                $this->ensureExistingNamesMatch(
                    'state',
                    $line,
                    $values['state_name_en'],
                    $values['state_name_my'],
                    $values['state_name_zh'],
                    $state->name_my,
                    $state->name_zh,
                );
            }

            $regionCacheKey = $state->id . "\0" . $values['region_name_en'];
            $region = $cache['regions_by_parent_and_name_en'][$regionCacheKey] ?? null;
            $this->validateImportEntity(
                $regionValues,
                $this->regionImportRules(),
                'region',
                $line,
            );
            $this->ensureImportNamesAreUnique(
                'region',
                (string) $state->id,
                $regionValues,
                $region,
                $cache['region_name_owners'],
                $line,
            );
            if ($region === null) {
                $region = Region::create([
                    'name_en' => $values['region_name_en'],
                    'name_my' => $values['region_name_my'],
                    'name_zh' => $values['region_name_zh'],
                    'state_id' => $state->id,
                    'latitude' => $values['region_latitude'],
                    'longitude' => $values['region_longitude'],
                ]);
                $cache['regions_by_parent_and_name_en'][$regionCacheKey] = $region;
                $this->addImportNameOwner($cache['region_name_owners'], (string) $state->id, $region);
                $createdRegions++;
            } else {
                $this->ensureExistingNamesMatch(
                    'region',
                    $line,
                    $values['region_name_en'],
                    $values['region_name_my'],
                    $values['region_name_zh'],
                    $region->name_my,
                    $region->name_zh,
                );
            }

            $areaCacheKey = $region->id . "\0" . $values['area_name_en'];
            $area = $cache['areas_by_parent_and_name_en'][$areaCacheKey] ?? null;
            $this->validateImportEntity(
                $areaValues,
                $this->areaImportRules(),
                'area',
                $line,
            );
            $this->ensureImportNamesAreUnique(
                'area',
                (string) $region->id,
                $areaValues,
                $area,
                $cache['area_name_owners'],
                $line,
            );
            if ($area !== null) {
                $this->ensureExistingNamesMatch(
                    'area',
                    $line,
                    $values['area_name_en'],
                    $values['area_name_my'],
                    $values['area_name_zh'],
                    $area->name_my,
                    $area->name_zh,
                );
                throw new CsvImportException('regions.import_errors.duplicate_area', [
                    'name' => $values['area_name_en'],
                    'line' => $line,
                ]);
            }
            if (isset($seenAreaKeys[$areaKey])) {
                throw new CsvImportException('regions.import_errors.duplicate_area', [
                    'name' => $values['area_name_en'],
                    'line' => $line,
                ]);
            }
            $seenAreaKeys[$areaKey] = true;

            $area = Area::create([
                'name_en' => $values['area_name_en'],
                'name_my' => $values['area_name_my'],
                'name_zh' => $values['area_name_zh'],
                'region_id' => $region->id,
                'latitude' => $values['area_latitude'],
                'longitude' => $values['area_longitude'],
            ]);
            $cache['areas_by_parent_and_name_en'][$areaCacheKey] = $area;
            $this->addImportNameOwner($cache['area_name_owners'], (string) $region->id, $area);
            $createdAreas++;
        }

        return [
            'states' => $createdStates,
            'regions' => $createdRegions,
            'areas' => $createdAreas,
        ];
    }

    /**
     * @param array<int, string> $row
     * @return array{
     *   state_name_en:string,state_name_my:string,state_name_zh:string,state_latitude:string,state_longitude:string,
     *   region_name_en:string,region_name_my:string,region_name_zh:string,region_latitude:string,region_longitude:string,
     *   area_name_en:string,area_name_my:string,area_name_zh:string,area_latitude:string,area_longitude:string
     * }
     */
    private function importRowValues(array $row): array
    {
        $values = [
            'state_name_en' => trim($row[0]),
            'state_name_my' => trim($row[1]),
            'state_name_zh' => trim($row[2]),
            'state_latitude' => trim($row[3]),
            'state_longitude' => trim($row[4]),
            'region_name_en' => trim($row[5]),
            'region_name_my' => trim($row[6]),
            'region_name_zh' => trim($row[7]),
            'region_latitude' => trim($row[8]),
            'region_longitude' => trim($row[9]),
            'area_name_en' => trim($row[10]),
            'area_name_my' => trim($row[11]),
            'area_name_zh' => trim($row[12]),
            'area_latitude' => trim($row[13]),
            'area_longitude' => trim($row[14]),
        ];

        return $values;
    }

    private function importEntityValues(array $values, string $type): array
    {
        return match ($type) {
            'state' => [
                'name_en' => $values['state_name_en'],
                'name_my' => $values['state_name_my'],
                'name_zh' => $values['state_name_zh'],
                'latitude' => $values['state_latitude'],
                'longitude' => $values['state_longitude'],
            ],
            'region' => [
                'name_en' => $values['region_name_en'],
                'name_my' => $values['region_name_my'],
                'name_zh' => $values['region_name_zh'],
                'latitude' => $values['region_latitude'],
                'longitude' => $values['region_longitude'],
            ],
            'area' => [
                'name_en' => $values['area_name_en'],
                'name_my' => $values['area_name_my'],
                'name_zh' => $values['area_name_zh'],
                'latitude' => $values['area_latitude'],
                'longitude' => $values['area_longitude'],
            ],
        };
    }

    private function loadImportCache(array $rows): array
    {
        $states = State::query()->get(['id', 'name_en', 'name_my', 'name_zh']);
        $statesByNameEn = $states->keyBy('name_en');
        $parentStateIds = [];
        $regionNamesByStateName = [];
        foreach ($rows as $row) {
            $values = $this->importRowValues($row);
            $stateName = $values['state_name_en'];
            $regionNamesByStateName[$stateName][$values['region_name_en']] = true;
            if (isset($statesByNameEn[$stateName])) {
                $parentStateIds[$statesByNameEn[$stateName]->id] = true;
            }
        }

        $regions = $parentStateIds === []
            ? collect()
            : Region::query()->whereIn('state_id', array_keys($parentStateIds))->get([
                'id',
                'state_id',
                'name_en',
                'name_my',
                'name_zh',
            ]);
        $regionsByStateAndNameEn = $regions
            ->keyBy(fn(Region $region): string => $region->state_id . "\0" . $region->name_en);

        $parentRegionIds = [];
        foreach ($regionNamesByStateName as $stateName => $regionNames) {
            $state = $statesByNameEn[$stateName] ?? null;
            if ($state === null) {
                continue;
            }
            foreach (array_keys($regionNames) as $regionName) {
                $region = $regionsByStateAndNameEn[$state->id . "\0" . $regionName] ?? null;
                if ($region !== null) {
                    $parentRegionIds[$region->id] = true;
                }
            }
        }

        $areas = $parentRegionIds === []
            ? collect()
            : Area::query()->whereIn('region_id', array_keys($parentRegionIds))->get([
                'id',
                'region_id',
                'name_en',
                'name_my',
                'name_zh',
            ]);

        return [
            'states_by_name_en' => $statesByNameEn->all(),
            'regions_by_parent_and_name_en' => $regionsByStateAndNameEn->all(),
            'areas_by_parent_and_name_en' => $areas
                ->keyBy(fn(Area $area): string => $area->region_id . "\0" . $area->name_en)
                ->all(),
            'state_name_owners' => $this->indexImportNames($states),
            'region_name_owners' => $this->indexImportNames($regions, 'state_id'),
            'area_name_owners' => $this->indexImportNames($areas, 'region_id'),
        ];
    }

    private function indexImportNames(iterable $records, ?string $scopeColumn = null): array
    {
        $owners = [];
        foreach ($records as $record) {
            $scope = $scopeColumn === null ? '' : (string) $record->{$scopeColumn};
            foreach (['name_en', 'name_my', 'name_zh'] as $field) {
                $owners[$scope][$field][$record->{$field}][] = $record;
            }
        }

        return $owners;
    }

    private function addImportNameOwner(array &$owners, string $scope, State|Region|Area $record): void
    {
        foreach (['name_en', 'name_my', 'name_zh'] as $field) {
            $owners[$scope][$field][$record->{$field}][] = $record;
        }
    }

    private function ensureImportNamesAreUnique(
        string $type,
        string $scope,
        array $values,
        State|Region|Area|null $existingRecord,
        array $owners,
        int $line,
    ): void {
        foreach (['name_en', 'name_my', 'name_zh'] as $field) {
            foreach ($owners[$scope][$field][$values[$field]] ?? [] as $owner) {
                if ($owner->getKey() === $existingRecord?->getKey()) {
                    continue;
                }

                throw new CsvImportException('regions.import_errors.duplicate_name', [
                    'field' => $this->importColumnName($type, $field),
                    'name' => $values[$field],
                    'line' => $line,
                ]);
            }
        }
    }

    private function stateImportRules(): array
    {
        return array_merge(
            $this->importNameRules(),
            [
                'latitude' => ['required', 'numeric', 'between:-90,90', 'decimal:0,7'],
                'longitude' => ['required', 'numeric', 'between:-180,180', 'decimal:0,7'],
            ],
        );
    }

    private function regionImportRules(): array
    {
        return array_merge(
            $this->importNameRules(),
            [
                'latitude' => ['required', 'numeric', 'between:-90,90', 'decimal:0,7'],
                'longitude' => ['required', 'numeric', 'between:-180,180', 'decimal:0,7'],
            ],
        );
    }

    private function areaImportRules(): array
    {
        return array_merge(
            $this->importNameRules(),
            [
                'latitude' => ['required', 'numeric', 'between:-90,90', 'decimal:0,7'],
                'longitude' => ['required', 'numeric', 'between:-180,180', 'decimal:0,7'],
            ],
        );
    }

    private function importNameRules(): array
    {
        $rules = [];
        foreach (['name_en', 'name_my', 'name_zh'] as $field) {
            $rules[$field] = ['required', 'string', 'max:50'];
        }

        return $rules;
    }

    private function validateImportEntity(array $values, array $rules, string $type, int $line): void
    {
        $validator = Validator::make($values, $rules);
        if ($validator->passes()) {
            return;
        }

        $failures = $validator->failed();
        $field = array_key_first($failures);
        $failedRules = $field === null ? [] : $failures[$field];
        if (str_starts_with((string) $field, 'name_')) {
            $error = isset($failedRules['Max'])
                ? 'regions.import_errors.name_too_long'
                : 'regions.import_errors.duplicate_name';
            throw new CsvImportException($error, [
                'field' => $this->importColumnName($type, $field),
                'name' => $values[$field] ?? '',
                'line' => $line,
            ]);
        }

        if (in_array($field, ['latitude', 'longitude'], true)) {
            throw new CsvImportException('regions.import_errors.invalid_coordinate', [
                'field' => $this->importColumnName($type, $field),
                'line' => $line,
            ]);
        }

        throw new CsvImportException('regions.import_errors.invalid_value', [
            'field' => $this->importColumnName($type, (string) $field),
            'line' => $line,
        ]);
    }

    private function ensureCsvNamesAreUnique(
        array &$seenNames,
        string $type,
        string $scope,
        string $identity,
        array $values,
        int $line,
    ): void {
        foreach (['name_en', 'name_my', 'name_zh'] as $field) {
            $key = $type . "\0" . $scope . "\0" . $field . "\0" . $values[$field];
            if (isset($seenNames[$key]) && $seenNames[$key] !== $identity) {
                throw new CsvImportException('regions.import_errors.duplicate_name', [
                    'field' => $this->importColumnName($type, $field),
                    'name' => $values[$field],
                    'line' => $line,
                ]);
            }
            $seenNames[$key] = $identity;
        }
    }

    private function importColumnName(string $type, string $field): string
    {
        return $type . '_' . $field;
    }

    private function ensureExistingNamesMatch(
        string $type,
        int $line,
        string $nameEn,
        string $nameMy,
        string $nameZh,
        string $existingNameMy,
        string $existingNameZh,
    ): void {
        if (trim($nameMy) !== trim($existingNameMy) || trim($nameZh) !== trim($existingNameZh)) {
            throw new CsvImportException('regions.import_errors.name_mismatch', [
                'type' => $type,
                'name' => $nameEn,
                'line' => $line,
            ]);
        }
    }

    /**
     * Store a new state.
     */
    public function storeState(StoreStateRequest $request): RedirectResponse
    {
        $state = State::create($request->validated());

        activity(ActivityLogName::State->value)
            ->causedBy($request->user())
            ->performedOn($state)
            ->event(ActivityLogEvent::Created->value)
            ->log('state_created');

        return redirect()->route('regions.index')->with('success', 'regions.state_created');
    }

    /**
     * Update an existing state.
     */
    public function updateState(UpdateStateRequest $request, State $state): RedirectResponse
    {
        $state->update($request->validated());

        activity(ActivityLogName::State->value)
            ->causedBy($request->user())
            ->performedOn($state)
            ->event(ActivityLogEvent::Updated->value)
            ->log('state_updated');

        return redirect()->route('regions.index')->with('success', 'regions.state_updated');
    }

    /**
     * Delete a state.
     */
    public function destroyState(Request $request, State $state): RedirectResponse
    {
        if ($state->regions()->exists()) {
            return back()->withErrors(['delete' => 'regions.state_delete_failed']);
        }

        $state->delete();

        activity(ActivityLogName::State->value)
            ->causedBy($request->user())
            ->performedOn($state)
            ->event(ActivityLogEvent::Deleted->value)
            ->log('state_deleted');

        return redirect()->route('regions.index')->with('success', 'regions.state_deleted');
    }

    public function bulkDestroyStates(Request $request): RedirectResponse
    {
        $ids = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct', 'exists:states,id'],
        ])['ids'];

        $deletableIds = State::query()->whereIn('id', $ids)->whereDoesntHave('regions')->pluck('id');

        $deletedCount = State::query()->whereIn('id', $deletableIds)->delete();

        if ($deletedCount === 0) {
            return back()->with('error', __('common.bulk_delete_failed'));
        }

        activity(ActivityLogName::State->value)
            ->causedBy($request->user())
            ->event(ActivityLogEvent::BulkDeleted->value)
            ->withProperties(['ids' => $deletableIds])
            ->log('states_bulk_deleted');

        return redirect()
            ->route('regions.index')
            ->with('success', 'common.bulk_deleted')
            ->with('deleted_count', $deletedCount);
    }

    /**
     * Store a new region.
     */
    public function storeRegion(StoreRegionRequest $request): RedirectResponse
    {
        $region = Region::create($request->validated());

        activity(ActivityLogName::Region->value)
            ->causedBy($request->user())
            ->performedOn($region)
            ->event(ActivityLogEvent::Created->value)
            ->log('region_created');

        return redirect()->route('regions.index')->with('success', 'regions.region_created');
    }

    /**
     * Update an existing region.
     */
    public function updateRegion(UpdateRegionRequest $request, Region $region): RedirectResponse
    {
        $region->update($request->validated());

        activity(ActivityLogName::Region->value)
            ->causedBy($request->user())
            ->performedOn($region)
            ->event(ActivityLogEvent::Updated->value)
            ->log('region_updated');

        return redirect()->route('regions.index')->with('success', 'regions.region_updated');
    }

    /**
     * Delete a region.
     */
    public function destroyRegion(Request $request, Region $region): RedirectResponse
    {
        if ($region->areas()->exists()) {
            return back()->withErrors(['delete' => 'regions.region_delete_failed']);
        }

        $region->delete();

        activity(ActivityLogName::Region->value)
            ->causedBy($request->user())
            ->performedOn($region)
            ->event(ActivityLogEvent::Deleted->value)
            ->log('region_deleted');

        return redirect()->route('regions.index')->with('success', 'regions.region_deleted');
    }

    /**
     * Bulk delete regions.
     */
    public function bulkDestroyRegions(Request $request): RedirectResponse
    {
        $ids = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'exists:regions,id'],
        ])['ids'];

        $deletableIds = Region::query()->whereIn('id', $ids)->whereDoesntHave('areas')->pluck('id');

        $deletedCount = Region::query()->whereIn('id', $deletableIds)->delete();

        if ($deletedCount === 0) {
            return back()->with('error', __('common.bulk_delete_failed'));
        }

        activity(ActivityLogName::Region->value)
            ->causedBy($request->user())
            ->event(ActivityLogEvent::BulkDeleted->value)
            ->withProperties(['ids' => $deletableIds])
            ->log('regions_bulk_deleted');

        return redirect()
            ->route('regions.index')
            ->with('success', 'common.bulk_deleted')
            ->with('deleted_count', $deletedCount);
    }

    /**
     * Store a new area.
     */
    public function storeArea(StoreAreaRequest $request): RedirectResponse
    {
        $area = Area::create($request->validated());

        activity(ActivityLogName::Area->value)
            ->causedBy($request->user())
            ->performedOn($area)
            ->event(ActivityLogEvent::Created->value)
            ->log('area_created');

        return redirect()->route('regions.index')->with('success', 'regions.area_created');
    }

    /**
     * Update an existing area.
     */
    public function updateArea(UpdateAreaRequest $request, Area $area): RedirectResponse
    {
        $area->update($request->validated());

        activity(ActivityLogName::Area->value)
            ->causedBy($request->user())
            ->performedOn($area)
            ->event(ActivityLogEvent::Updated->value)
            ->log('area_updated');

        return redirect()->back()->with('success', 'regions.area_updated');
    }

    /**
     * Delete an area.
     */
    public function destroyArea(Request $request, Area $area): RedirectResponse
    {
        $area->delete();

        activity(ActivityLogName::Area->value)
            ->causedBy($request->user())
            ->performedOn($area)
            ->event(ActivityLogEvent::Deleted->value)
            ->log('area_deleted');

        return redirect()->route('regions.index')->with('success', 'regions.area_deleted');
    }

    /**
     * Bulk delete areas.
     */
    public function bulkDestroyAreas(Request $request): RedirectResponse
    {
        $ids = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct', 'exists:areas,id'],
        ])['ids'];

        $deleted = Area::query()->whereIn('id', $ids)->delete();

        if ($deleted === 0) {
            return back()->with('error', __('common.bulk_delete_failed'));
        }

        activity(ActivityLogName::Area->value)
            ->causedBy($request->user())
            ->event(ActivityLogEvent::BulkDeleted->value)
            ->withProperties(['ids' => $ids])
            ->log('areas_bulk_deleted');

        return redirect()
            ->route('regions.index')
            ->with('success', 'common.bulk_deleted')
            ->with('deleted_count', $deleted);
    }
}
