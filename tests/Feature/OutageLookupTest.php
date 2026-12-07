<?php

namespace Tests\Feature;

use App\Models\SiteNotice;
use App\Models\ZipRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** /outages: a customer's ZIP against the Outage Banner's affected ZIPs; otherwise their utility to call. */
class OutageLookupTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_zip_lookup(): void
    {
        $range = ZipRange::with('market')->first();
        $served = str_pad((string) $range->zip_from, 5, '0', STR_PAD_LEFT);
        $this->get('/outages')->assertOk()->assertSee('Is the power out?');
        $this->get('/outages?zip=12')->assertSee('Enter a 5-digit ZIP code.');
        $this->get('/outages?zip='.$served)->assertSee('No known outage in '.$served)->assertSee($range->market->description);

        SiteNotice::create(['tone' => 'outage', 'title' => 'Storm outage', 'message' => 'Crews are out.', 'zips' => substr($served, 0, 3).', 99999']);
        $this->get('/outages?zip='.$served)->assertSee('Yes, there\'s a known outage in '.$served, false)->assertSee('Storm outage');
        $this->get('/outages?zip=10001')->assertSee('No known outage in 10001')->assertSee("We don't serve that ZIP code", false);
        $this->get('/plans.html')->assertSee('Check your ZIP');

        // A notice with no ZIPs covers everywhere; an info notice isn't an outage
        SiteNotice::query()->update(['ended_at' => now()]);
        SiteNotice::create(['tone' => 'info', 'title' => 'Office closed', 'message' => 'x']);
        $this->get('/outages?zip='.$served)->assertSee('No known outage');
    }
}
