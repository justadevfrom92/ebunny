<?php

namespace Tests\Feature;

use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\User;
use App\Models\WeatherNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WeatherNoticeTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_weather_notice_reaches_customers_in_the_zips(): void
    {
        $c = Customer::where('status', 'Good - On Flow')->whereNotNull('phone')->whereNotNull('email')->firstOrFail();
        $zip = substr($c->zip, 0, 5);
        $expected = WeatherNotice::recipients([$zip])->count();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->actingAs($admin, 'web')->get(route('rodeo.weather', ['kind' => 'freeze', 'zips' => $zip]))->assertOk()->assertSee(number_format($expected).' customer')->assertSee('hard freeze');
        $this->post(route('rodeo.weather.send'), ['kind' => 'freeze', 'zips' => 'abc', 'channel' => 'Both', 'subject' => 'x', 'message' => 'y'])->assertSessionHasErrors('zips');
        $this->post(route('rodeo.weather.send'), ['kind' => 'freeze', 'zips' => $zip, 'channel' => 'SMS', 'message' => 'Freeze tonight. Keep the thermostat steady.'])->assertRedirect();

        $w = WeatherNotice::latest('id')->firstOrFail();
        $this->assertSame([$expected, 0], [$w->customers, $w->emails]);
        $this->assertTrue(ContactLog::where('customer_id', $c->id)->where('template', 'Weather notice')->where('channel', 'SMS')->exists());
        $this->get(route('rodeo.weather'))->assertSee('#'.$w->id)->assertSee($zip);
    }
}
