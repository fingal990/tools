<?php

namespace Tests\Feature\Stats;

use App\Models\StatEvent;
use App\Models\StatOnlineVisitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StatsPingTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-03-10 02:00:00', 'UTC'));
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10', 'HTTP_USER_AGENT' => self::BROWSER]);
    }

    public function test_an_open_page_keeps_the_visitor_online_without_counting_a_view(): void
    {
        $this->get('/')->assertOk()->assertSee('data-stats-ping="'.route('stats.ping').'"', false);

        $this->travel(20)->minutes();
        $this->postJson('/stats/ping')->assertNoContent();

        $this->assertSame(1, StatEvent::query()->count());
        $this->assertSame('2027-03-10 02:20:00', StatOnlineVisitor::query()->sole()->last_seen_at->toDateTimeString());

        // Reading for 40 minutes with pings is still one visit.
        $this->travel(20)->minutes();
        $this->postJson('/stats/ping')->assertNoContent();
        $this->travel(5)->minutes();
        $this->get('/products')->assertOk();

        $this->assertSame([true, false], StatEvent::query()->orderBy('id')->pluck('is_entry')->all());
    }

    public function test_pings_never_create_visitors_and_ignore_robots(): void
    {
        $this->postJson('/stats/ping')->assertNoContent();
        $this->assertSame(0, StatOnlineVisitor::query()->count());

        $this->get('/')->assertOk();
        $this->travel(3)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10', 'HTTP_USER_AGENT' => 'curl/8.4.0'])->postJson('/stats/ping')->assertNoContent();

        $this->assertSame('2027-03-10 02:00:00', StatOnlineVisitor::query()->sole()->last_seen_at->toDateTimeString());
    }

    public function test_pings_have_their_own_rate_limit(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/stats/ping')->assertNoContent();
        }

        $this->postJson('/stats/ping')->assertTooManyRequests();

        // Pinging does not use up the limit of the quote inquiry form.
        $this->post('/contact', [])->assertSessionHasErrors();
    }
}
