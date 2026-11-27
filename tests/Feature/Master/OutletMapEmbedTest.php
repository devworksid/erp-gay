<?php

namespace Tests\Feature\Master;

use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OutletMapEmbedTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->master()->create();
    }

    public function test_detail_with_coordinates_shows_map_iframe_and_actions(): void
    {
        config(['services.google_maps.embed_key' => null]);
        $outlet = Outlet::factory()->create(['name' => 'Toko Peta', 'latitude' => -7.4722, 'longitude' => 112.4338]);

        $this->actingAs($this->master)->get(route('master.outlets.show', $outlet))
            ->assertOk()
            ->assertSee('<iframe src="https://maps.google.com/maps?q=-7.4722%2C112.4338&amp;z=17&amp;output=embed"', false)
            ->assertSee('title="Peta lokasi Toko Peta"', false)
            ->assertSee('loading="lazy"', false)
            ->assertSee('referrerpolicy="no-referrer-when-downgrade"', false)
            ->assertSee('href="https://www.google.com/maps?q=-7.4722%2C112.4338"', false)
            ->assertSee('href="https://www.google.com/maps/dir/?api=1&amp;destination=-7.4722%2C112.4338"', false)
            ->assertSee('Salin koordinat')
            ->assertSee('-7.4722, 112.4338')
            ->assertDontSee('Titik lokasi belum ditandai.');
    }

    public function test_detail_uses_embed_api_when_key_is_set(): void
    {
        config(['services.google_maps.embed_key' => 'KEY&x=1']);
        $outlet = Outlet::factory()->create(['latitude' => -7.4722, 'longitude' => 112.4338]);

        $this->actingAs($this->master)->get(route('master.outlets.show', $outlet))
            ->assertOk()
            ->assertSee('src="https://www.google.com/maps/embed/v1/place?key=KEY%26x%3D1&amp;q=-7.4722%2C112.4338&amp;zoom=17"', false);
    }

    public function test_detail_without_coordinates_shows_placeholder(): void
    {
        $outlet = Outlet::factory()->withoutLocation()->create();

        $this->actingAs($this->master)->get(route('master.outlets.show', $outlet))
            ->assertOk()
            ->assertSee('Titik lokasi belum ditandai.')
            ->assertSee('Tandai lokasi')
            ->assertSee('href="'.route('master.outlets.edit', $outlet).'"', false)
            ->assertDontSee('<iframe', false)
            ->assertDontSee('Buka di Google Maps')
            ->assertDontSee('Petunjuk arah')
            ->assertDontSee('Salin koordinat');
    }
}
