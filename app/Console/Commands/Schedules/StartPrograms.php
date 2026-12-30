<?php

namespace App\Console\Commands\Schedules;

use App\Models\Onair;
use App\Models\Program;
use App\Models\ProgramSchedule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class StartPrograms extends Command
{
    protected $signature = 'programs:start';

    protected $description = 'Start scheduled programs that are ready to go on air.';

    public function handle(): int
    {
        $processed = 0;
        $failed = 0;

        if ($this->hasLiveLocution()) {
            $expired = $this->expireDueSchedules();
            if ($expired > 0) $this->warn("Expired program schedules: {$expired}.");

            $this->info('Scheduled programs skipped because a live locution is on air.');
            return self::SUCCESS;
        }

        $schedules = ProgramSchedule::query()
            ->with('program')
            ->where('recurrence_type', 'date')
            ->whereIn('action', ['start_program', 'finish_program'])
            ->where('status', 'pending')
            ->where('scheduled_at', '<=', now())
            ->whereHas('program', fn ($query) => $query->active())
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->get();

        if ($schedules->isEmpty()) {
            $this->expireDueSchedules();
            $this->handleWeeklySchedules();
            $this->startDefaultAutoDjWhenIdle();
            return self::SUCCESS;
        }

        $finishSchedules = $schedules->where('action', 'finish_program')->values();
        $startSchedules = $schedules->where('action', 'start_program')->values();

        foreach ($finishSchedules as $finishSchedule) {
            try {
                DB::transaction(function () use ($finishSchedule, &$processed) {
                    $this->finishProgram($finishSchedule->program, $finishSchedule);
                    $processed++;
                });
            } catch (Throwable $exception) {
                ProgramSchedule::query()
                    ->whereKey($finishSchedule->id)
                    ->where('status', 'pending')
                    ->update(['status' => 'failed']);

                $failed++;
                report($exception);
            }
        }

        if ($startSchedules->isNotEmpty()) {
            $latestSchedule = $startSchedules->pop();

            if ($startSchedules->isNotEmpty()) {
                ProgramSchedule::query()
                    ->whereKey($startSchedules->pluck('id')->all())
                    ->where('status', 'pending')
                    ->update(['status' => 'expired']);
            }

            try {
                DB::transaction(function () use ($latestSchedule, &$processed) {
                    $this->startProgram($latestSchedule->program, $latestSchedule);
                    $processed++;
                });
            } catch (Throwable $exception) {
                ProgramSchedule::query()
                    ->whereKey($latestSchedule->id)
                    ->where('status', 'pending')
                    ->update(['status' => 'failed']);

                $failed++;
                report($exception);
            }
        }

        $this->startDefaultAutoDjWhenIdle();

        if($failed > 0 ) $this->warn("Scheduled programs failed: {$failed}.");
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function selectPhrase(Program $program): array
    {
        if (empty($program->phrases)) return [];
        return collect($program->phrases)->random();
    }

    private function expireDueSchedules(): int
    {
        return ProgramSchedule::query()
            ->where('recurrence_type', 'date')
            ->whereIn('action', ['start_program', 'finish_program'])
            ->where('status', 'pending')
            ->where('scheduled_at', '<=', now())
            ->update(['status' => 'expired']);
    }

    private function handleWeeklySchedules(): void
    {
        $now = now();
        $dayOfWeek = $now->dayOfWeek;
        $currentTime = $now->format('H:i:s');

        $weeklySchedules = ProgramSchedule::query()
            ->with('program')
            ->weekly()
            ->where('status', 'pending')
            ->where('day_of_week', $dayOfWeek)
            ->whereHas('program', fn ($query) => $query->active())
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();

        if ($weeklySchedules->isEmpty()) {
            return;
        }

        $activeSchedule = $weeklySchedules->last(function (ProgramSchedule $schedule) use ($currentTime) {
            if (! $schedule->start_time || $currentTime < $schedule->start_time) {
                return false;
            }

            if ($schedule->end_time && $currentTime >= $schedule->end_time) {
                return false;
            }

            return true;
        });

        $currentOnair = Onair::live()->first();

        if ($activeSchedule) {
            if ($currentOnair && $currentOnair->program_id === $activeSchedule->program_id) {
                return;
            }

            DB::transaction(function () use ($activeSchedule) {
                Onair::live()->update([
                    'in_air' => false,
                    'allows_song_requests' => false,
                ]);

                $activeSchedule->program->onair()->create([
                    'user_id' => $activeSchedule->program->user_id,
                    'execution_mode' => $activeSchedule->program->execution_mode,
                    'phrase' => $this->selectPhrase($activeSchedule->program),
                    'allows_song_requests' => false,
                ]);
            });

            return;
        }

        if ($currentOnair) {
            $shouldFinish = $weeklySchedules->contains(function (ProgramSchedule $schedule) use ($currentOnair, $currentTime) {
                return $schedule->program_id === $currentOnair->program_id
                    && $schedule->end_time
                    && $currentTime >= $schedule->end_time;
            });

            if ($shouldFinish) {
                Onair::live()
                    ->where('program_id', $currentOnair->program_id)
                    ->update([
                        'in_air' => false,
                        'allows_song_requests' => false,
                    ]);
            }
        }
    }

    private function finishProgram(Program $program, ProgramSchedule $schedule): void
    {
        Onair::live()
            ->where('program_id', $program->id)
            ->update([
                'in_air' => false,
                'allows_song_requests' => false,
            ]);

        $schedule->update(['status' => 'completed']);
    }

    private function hasLiveLocution(): bool
    {
        return Onair::live()
            ->where('execution_mode', 'live')
            ->exists();
    }

    private function startProgram(Program $program, ProgramSchedule $schedule): void
    {
        Onair::live()->update([
            'in_air' => false,
            'allows_song_requests' => false,
        ]);

        $schedule->update(['status' => 'completed']);

        $program->onair()->create([
            'user_id' => $program->user_id,
            'execution_mode' => $program->execution_mode,
            'phrase' => $this->selectPhrase($program),
            'allows_song_requests' => false,
        ]);
    }

    private function startDefaultAutoDjWhenIdle(): void
    {
        if(Onair::live()->exists()) return;

        $autoDj = Program::query()
            ->where('execution_mode', 'auto_dj')
            ->where('is_default_auto_dj', true)
            ->first();

        if(!$autoDj) return;

        $autoDj->onair()->create([
            'user_id' => $autoDj->user_id,
            'execution_mode' => 'auto_dj',
            'phrase' => $this->selectPhrase($autoDj),
            'allows_song_requests' => false,
        ]);
    }
}
