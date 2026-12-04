<?php

namespace App\Console\Commands;

use App\Models\GriotPost;
use App\Services\Griot\GriotTeller;
use App\Services\Griot\GriotTimeline;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Speaks new timeline posts in the Griot's voice (radio/griot-voice.mjs: Kokoro with a blended voice,
 * lowered and warmed, after a talking-drum call). Clips are static files under public/generated/griot,
 * which the host serves with byte ranges for phones. A failure leaves the post silent, never missing.
 *
 * --since-days=N re-records the clips of posts created in the last N days (after the voice changed), in
 * batches of griot.voice.per_run, until done or --limit posts are re-recorded. Posts whose clip was already
 * made with the current voice (same file name) are skipped, so an interrupted run can simply be started again.
 */
class GriotVoice extends Command
{
    protected $signature = 'griot:voice
        {--audition : Write sample clips to storage/app/griot/audition}
        {--since-days= : Re-record the clips of posts created in the last N days, even if they have audio}
        {--limit= : With --since-days, stop after re-recording this many posts}';

    protected $description = 'Record the Griot speaking new live timeline posts';

    public function handle(GriotTimeline $timeline, GriotTeller $teller): int
    {
        if ($this->option('audition')) {
            return $this->run_(['--audition', storage_path('app/griot/audition')]) ? self::SUCCESS : self::FAILURE;
        }
        if ($this->option('since-days') !== null) {
            return $this->rerecord($timeline, $teller);
        }
        if (!$timeline->ready() || !config('griot.voice.enabled')) {
            return self::SUCCESS;
        }
        // After a failure, wait before trying again rather than re-running Kokoro every minute.
        if (Cache::has('griot-voice:failed')) {
            return self::SUCCESS;
        }
        $posts = GriotPost::with(['match.homeTeam', 'match.awayTeam'])
            ->whereNull('audio_path')->where('updated_at', '>=', now()->subHours(24))
            // With the writer on, give it two minutes to word the post before the Griot speaks it.
            ->when(config('griot.writer.enabled'), fn ($q) => $q->where(fn ($q) => $q->whereNotNull('written')->orWhere('updated_at', '<=', now()->subMinutes(2))))
            ->orderBy('seq')->limit((int) config('griot.voice.per_run', 6))->get();
        if ($posts->isEmpty()) {
            return self::SUCCESS;
        }
        $done = $this->voice($posts, $teller);
        if ($done === null) {
            Cache::put('griot-voice:failed', true, now()->addMinutes(15));
        }
        $this->info('Clips recorded: '.($done ?? 0));

        return self::SUCCESS;
    }

    /** Re-record recent clips batch by batch (each batch is one Node run with its own timeout). */
    private function rerecord(GriotTimeline $timeline, GriotTeller $teller): int
    {
        $days = filter_var($this->option('since-days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $limit = $this->option('limit') === null ? null : filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($days === false || $limit === false) {
            $this->error('--since-days and --limit take a whole number of 1 or more.');

            return self::INVALID;
        }
        if (!$timeline->ready()) {
            $this->warn('The Griot timeline tables are not there yet.');

            return self::SUCCESS;
        }
        $batch = max(1, (int) config('griot.voice.per_run', 6));
        $query = GriotPost::where('created_at', '>=', now()->subDays($days));
        $this->info("Re-recording Griot clips of posts from the last {$days} day(s): ".$query->count().' post(s)'
            .($limit ? ", at most {$limit}" : '').", {$batch} a run.");

        $lastId = 0;
        $recorded = $skipped = 0;
        while ($limit === null || $recorded < $limit) {
            $posts = (clone $query)->with(['match.homeTeam', 'match.awayTeam'])->where('id', '>', $lastId)->orderBy('id')
                ->limit($batch)->get();
            if ($posts->isEmpty()) {
                break;
            }
            $lastId = $posts->last()->id;
            // Already made with the current voice: the clip's name would not change.
            $todo = $posts->reject(fn (GriotPost $post) => $post->audio_path === $this->clipPath($post, $teller->speech($post, 'en'))
                && is_file(public_path($post->audio_path)));
            $skipped += $posts->count() - $todo->count();
            if ($limit !== null) {
                $todo = $todo->take($limit - $recorded);
            }
            if ($todo->isEmpty()) {
                continue;
            }
            $done = $this->voice($todo, $teller);
            if ($done === null) {
                $this->error("Stopped after {$recorded} clip(s): the voice run failed (see above). Run the command again to carry on.");

                return self::FAILURE;
            }
            $recorded += $done;
            $this->line("  {$recorded} re-recorded, {$skipped} already current (up to post {$lastId})");
        }
        $this->info("Done: {$recorded} clip(s) re-recorded, {$skipped} already current.");

        return self::SUCCESS;
    }

    /** Record clips for these posts and link them; returns how many were linked, or null when the run failed. */
    private function voice(Collection $posts, GriotTeller $teller): ?int
    {
        $jobs = $posts->map(function (GriotPost $post) use ($teller) {
            $text = $teller->speech($post, 'en');

            return ['id' => $post->id, 'kind' => $post->kind, 'text' => $text, 'out' => public_path($this->clipPath($post, $text))];
        })->values()->all();

        $file = storage_path('app/griot/jobs-'.getmypid().'.json');
        File::ensureDirectoryExists(dirname($file));
        File::put($file, json_encode($jobs));
        try {
            $done = $this->run_(['--jobs', $file]);
        } finally {
            File::delete($file);
        }
        if ($done === null) {
            return null;
        }
        $public = realpath(public_path('generated/griot'));
        $linked = 0;
        foreach ($done as $clip) {
            $post = $posts->firstWhere('id', $clip['id'] ?? null);
            $path = realpath((string) ($clip['out'] ?? ''));
            if (!$post || !$path || !$public || !str_starts_with($path, $public.DIRECTORY_SEPARATOR)) {
                continue;
            }
            $old = $post->audio_path ? realpath(public_path($post->audio_path)) : false;
            $post->update(['audio_path' => ltrim(str_replace(realpath(public_path()), '', $path), DIRECTORY_SEPARATOR)]);
            // The clip it replaces goes, but only from our own folder.
            if ($old && $old !== $path && str_starts_with($old, $public.DIRECTORY_SEPARATOR)) {
                File::delete($old);
            }
            $linked++;
        }

        return $linked;
    }

    /** generated/griot/{match}/{post}-{hash}.mp3: the hash changes with the words, the voice and its version. */
    private function clipPath(GriotPost $post, string $text): string
    {
        $voice = implode('|', [$text, config('griot.voice.blend'), (string) config('griot.voice.speed'), config('griot.voice.version')]);

        return "generated/griot/{$post->match_id}/{$post->id}-".substr(sha1($voice), 0, 8).'.mp3';
    }

    private function run_(array $args): ?array
    {
        $process = new Process([config('griot.voice.node'), base_path('radio/griot-voice.mjs'), ...$args], base_path('radio'), [
            'RADIO_TTS_CACHE' => config('radio.cache'),
            'GRIOT_FFMPEG' => config('griot.voice.ffmpeg'),
            'GRIOT_VOICE_BLEND' => config('griot.voice.blend'),
            'GRIOT_VOICE_SPEED' => (string) config('griot.voice.speed'),
        ], null, 300);
        try {
            $process->mustRun();
            $result = json_decode(collect(explode("\n", trim($process->getOutput())))->last() ?? '', true);

            return is_array($result) ? $result : null;
        } catch (Throwable $e) {
            Log::warning('Griot voice failed', ['error' => mb_substr($process->getErrorOutput() ?: $e->getMessage(), 0, 500)]);
            $this->error('Griot voice failed: '.mb_substr($process->getErrorOutput() ?: $e->getMessage(), 0, 500));

            return null;
        }
    }
}
