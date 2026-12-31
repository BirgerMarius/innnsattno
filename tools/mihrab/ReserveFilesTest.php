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
                        $this->assertSame($irn, $res->viewData('days'));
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
