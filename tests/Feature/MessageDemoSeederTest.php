<?php

namespace Tests\Feature;

use App\Enums\MessageCategory;
use App\Models\MessageThread;
use App\Models\Product;
use App\Models\User;
use App\Services\MessageService;
use Database\Seeders\MessageDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MessageDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_warns_without_master_or_asm(): void
    {
        User::factory()->master()->create();

        $this->artisan('db:seed', ['--class' => MessageDemoSeeder::class])
            ->expectsOutputToContain('Master dan satu akun ASM')
            ->assertExitCode(0);

        $this->assertSame(0, MessageThread::count());
    }

    public function test_seeds_threads_as_described(): void
    {
        $master = User::factory()->master()->create();
        User::factory()->asm()->count(2)->create();
        $sku = Product::factory()->pending()->create();

        $this->seed(MessageDemoSeeder::class);
        $this->seed(MessageDemoSeeder::class); // dijalankan ulang: tidak digandakan

        $threads = MessageThread::with('messages')->get();
        $this->assertCount(6, $threads);
        $this->assertEqualsCanonicalizing(MessageCategory::values(), $threads->pluck('category')->map->value->unique()->values()->all());
        $this->assertSame(2, $threads->where('status.value', 'closed')->count());
        $this->assertTrue($threads->every(fn (MessageThread $t) => $t->messages->count() >= 2 && $t->messages->count() <= 6));
        $this->assertTrue($threads->every(fn (MessageThread $t) => $t->messages->first()->created_at->gte(now()->subDays(11))));
        $this->assertSame(2, app(MessageService::class)->unreadCountFor($master));
        $this->assertSame(1, $threads->whereNotNull('related_id')->count());
        $this->assertTrue($threads->firstWhere('related_id', '!=', null)->related->is($sku));
    }
}
