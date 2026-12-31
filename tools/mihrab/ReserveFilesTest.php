<?php

use App\Services\PrayerTimeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Run explicitly in an isolated test container with the private archive mounted read-only. */
class ReserveFilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_entire_private_year(): void
    {
        $directory = sys_get_temp_dir().'/reserve-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        try {
            Mail::fake();
            Carbon::setTestNow(Carbon::parse('2026-12-31 13:00', 'Europe/Oslo'));
            config(['services.prayer_times.api_token' => 'synthetic', 'prayer_reserve.directory' => $directory]);
            foreach (config('prayer_reserve.months') as $name => $hashes) {
                copy('/candidates/'.$name, "$directory/$name");
                if (str_ends_with($name, '-01.json')) {
                    foreach (['approved', 'active'] as $marker) {
                        file_put_contents("$directory/".basename($name, '.json').'.'.$marker, $hashes['file']."\n");
                    }
                }
            }
            $sequence = Http::fakeSequence();
            foreach (['check', 'approve', 'activate'] as $action) {
                $sequence->push(file_get_contents('/cert.json'));
                $this->artisan('prayer:reserve '.$action)->assertSuccessful();
            }
            foreach (config('prayer_reserve.places') as $slug => $place) {
                $url = "/$slug/bonnetider";
                $print = "$url/utskrift?year=2027&return_to=".rawurlencode("$url?year=2027&month=2");
                $page = $this->get("$url?year=2027&month=2")->assertOk()->assertSee('Mihrab Methods');
                file_put_contents("/out/$slug-february.html", $page->getContent());
                foreach (['year' => range(1, 12), 'first' => range(1, 3), 'rest' => range(2, 12)] as $key => $months) {
                    $query = $key === 'year' ? 'scope=year' : http_build_query(['scope' => 'selected', 'months' => $months]);
                    $res = $this->get("$print&$query")->assertOk()->assertSee('window.print();', false);
                    $this->assertSame($months, array_keys($res->viewData('statuses')));
                    foreach ($res->viewData('statuses') as $month => $status) {
                        $file = sprintf('%s/%s-2027-%02d.json', $directory, $slug, $month);
                        $this->assertSame(json_decode(file_get_contents($file), true)['days'], $status['days']);
                        $this->assertSame('Mihrab Methods', $status['source']);
                    }
                    file_put_contents("/out/$slug-$key.html", $res->getContent());
                }
            }
            Http::assertSentCount(3);
            $count = 0;
            foreach (range(1, 12) as $month) {
                Carbon::setTestNow(Carbon::createMidnightDate(2027, $month, 1, 'Europe/Oslo')->subMinute());
                foreach (config('prayer_reserve.places') as $slug => $place) {
                    $name = sprintf('%s-2027-%02d', $slug, $month);
                    $data = json_decode(file_get_contents("$directory/$name.json"), true);
                    $irn = $data['days'];
                    $count += count($irn) * 5;
                    $query = "?year=2027&month=$month";
                    $url = "/$slug/bonnetider";
                    $sequence->push([]);
                    foreach (['page' => '', 'print' => '/utskrift'] as $key => $suffix) {
                        $res = $this->get($url.$suffix.$query)->assertOk()->assertSee('Mihrab Methods 1.40.1');
                        $this->assertSame($irn, $key === 'page' ? $res->viewData('days') : $res->viewData('statuses')[$month]['days']);
                        file_put_contents("/out/$name-$key.html", $res->getContent());
                    }
                    $last = count($irn) - 1;
                    $irn[$last]['isha'] = '19:59';
                    $sequence->push($irn);
                    app(PrayerTimeService::class)->refreshMonth($place['id'], 2027, $month);
                    $res = $this->get($url.'/utskrift'.$query)->assertSee('Sperret')->assertDontSee('window.print');
                    file_put_contents("/out/$name-block.html", $res->getContent());
                    $sequence->push($data['days']);
                    app(PrayerTimeService::class)->refreshMonth($place['id'], 2027, $month);
                    $res = $this->get($url.'/utskrift'.$query)->assertSee('Kilde: IRN')->assertDontSee('Mihrab');
                    file_put_contents("/out/$name-irn.html", $res->getContent());
                    if ($month === 1) {
                        $res = $this->get($url.'/utskrift?year=2027&scope=year')
                            ->assertOk()->assertSeeInOrder(['Kilde: IRN', 'Mihrab Methods']);
                        file_put_contents("/out/$slug-mixed.html", $res->getContent());
                    }
                }
            }
            $this->assertSame(5475, $count);
            Http::assertSentCount(111);
            Mail::assertNothingSent();
        } finally {
            File::deleteDirectory($directory);
            Carbon::setTestNow();
        }
    }
}
