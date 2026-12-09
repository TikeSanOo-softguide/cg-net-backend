<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Region;
use App\Models\State;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RegionFormOptionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_area_form_receives_regions_beyond_the_paginated_table_page(): void
    {
        $admin = Admin::factory()->create();
        $state = State::create([
            'name_en' => 'Shan State',
            'name_my' => 'Shan State MY',
            'name_zh' => 'Shan State ZH',
            'latitude' => 21,
            'longitude' => 96,
        ]);

        foreach (range(1, 16) as $number) {
            Region::create([
                'name_en' => 'Region ' . $number,
                'name_my' => 'Region MY ' . $number,
                'name_zh' => 'Region ZH ' . $number,
                'state_id' => $state->id,
                'latitude' => 21,
                'longitude' => 96,
            ]);
        }

        $this->actingAs($admin, 'web')
            ->get('/regions')
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page
                ->component('Region/Index')
                ->has('states.data', 1)
                ->has('regions.data', 15)
                ->has('formStates', 1)
                ->has('formRegions', 16)
                ->where('formRegions.15.state_id', $state->id));
    }
}
