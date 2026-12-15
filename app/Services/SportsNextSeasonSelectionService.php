<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Cache;

class SportsNextSeasonSelectionService
{
    public function effectiveSeasonId(string $key, int $default): int
    {
        if (! Schema::hasTable('sportsnext_season_selections')) return $default;
        $selected = DB::table('sportsnext_season_selections')->where('competition_key', $key)->value('selected_season_id');
        return is_numeric($selected) ? (int) $selected : $default;
    }

    public function row(string $key, int $default): ?object
    {
        return Schema::hasTable('sportsnext_season_selections')
            ? DB::table('sportsnext_season_selections')->where('competition_key', $key)->first() : null;
    }

    /** Read-only label: database metadata first, then the matching local cache. */
    public function label(string $key, int $seasonId): ?string
    {
        $row = $this->row($key, $seasonId);
        if ($row && (int) ($row->api_current_season_id ?? 0) === $seasonId && trim((string) $row->api_current_season_name) !== '') return $row->api_current_season_name;
        if ($row && (int) ($row->candidate_season_id ?? 0) === $seasonId && trim((string) $row->candidate_name) !== '') return $row->candidate_name;
        $cached = Cache::get('schibsted_sports.'.$key.'.'.$seasonId.'.last_good');
        return is_array($cached) && trim((string) ($cached['seasonName'] ?? '')) !== '' ? $cached['seasonName'] : null;
    }

    public function setAutomatic(string $key, bool $enabled): void
    {
        $this->upsert($key, ['automatic_enabled' => $enabled, 'blocked_candidate_season_id' => $enabled ? null : ($this->row($key, 0)?->blocked_candidate_season_id)]);
    }

    public function select(string $key, int $seasonId, string $method, string $reason, bool $blockCandidate = false, ?int $fromOverride = null): void
    {
        DB::transaction(function () use ($key, $seasonId, $method, $reason, $blockCandidate, $fromOverride) {
            $row = DB::table('sportsnext_season_selections')->where('competition_key', $key)->lockForUpdate()->first();
            $from = $row?->selected_season_id ?? $fromOverride;
            $this->upsert($key, [
                'selected_season_id' => $seasonId,
                'automatic_enabled' => $blockCandidate ? false : ($row?->automatic_enabled ?? false),
                'blocked_candidate_season_id' => $blockCandidate ? ($row?->candidate_season_id ?? $from) : ($row?->blocked_candidate_season_id ?? null),
                'candidate_season_id' => null, 'candidate_name' => null, 'candidate_start_date' => null, 'candidate_end_date' => null,
                'candidate_observations' => 0, 'candidate_first_observed_at' => null, 'candidate_last_observed_at' => null,
                'status' => 'Byttet', 'status_reason' => $reason, 'notice_read_at' => null,
            ]);
            DB::table('sportsnext_season_switches')->insert(['competition_key' => $key, 'from_season_id' => $from, 'to_season_id' => $seasonId, 'method' => $method, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now()]);
            app(SportsNextSeasonReportService::class)->record($key, 'bytte', ['turnering'=>config('services.schibsted_sports.competitions.'.$key.'.name',$key),'fra'=>$from,'til'=>$seasonId,'type'=>$method,'begrunnelse'=>$reason,'tidspunkt'=>now()->toIso8601String()]);
        });
    }

    public function upsert(string $key, array $values): void
    {
        if (! Schema::hasTable('sportsnext_season_selections')) return;
        DB::table('sportsnext_season_selections')->insertOrIgnore([
            'competition_key' => $key,
            'automatic_enabled' => (bool) config('services.schibsted_sports.competitions.'.$key.'.automatic_default', false),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('sportsnext_season_selections')->where('competition_key', $key)->update($values + ['updated_at' => now()]);
    }
}
