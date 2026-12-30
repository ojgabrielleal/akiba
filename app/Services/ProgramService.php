<?php

namespace App\Services;

use App\Models\Program;
use Illuminate\Support\Facades\DB;
use App\Models\ProgramSchedule;
use App\Models\User;
use App\Processing\ImageProcess;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class ProgramService
{
    public function __construct(
        private ImageProcess $image,
    ) {}

    public function deactivate(Program $program): Program
    {
        $program = DB::transaction(function () use ($program) {
            $program->update(['is_active' => false]);

            return $program;
        });

        return $program;
    }

    public function store(User $user, User $responsible, array $data, ?UploadedFile $image = null): Program
    {
        $program = DB::transaction(function () use ($user, $responsible, $data, $image) {
            $program = $this->storeStoreProgram($responsible, $data, $image);

            if ($program->is_default_auto_dj) {
                $this->storeClearOtherDefaultAutoDjPrograms($program);
            }

            $this->storeStoreAirtimes($program, $data);
            $this->storeStoreSchedules($program, $user, $data);

            return $program;
        });

        return $program;
    }

    private function storeStoreProgram(User $responsible, array $data, ?UploadedFile $image = null): Program
    {
        return Program::create([
            'user_id' => $this->resolveProgramHostId($responsible, $data),
            'name' => $data['name'],
            'image' => $this->image->store('programs', $image),
            'access_type' => $data['execution_mode'] === 'auto_dj' ? null : $data['access_type'],
            'execution_mode' => $data['execution_mode'],
            'is_default_auto_dj' => filter_var($data['is_default_auto_dj'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'phrases' => $data['phrases'] ?? [],
        ]);
    }

    private function resolveProgramHostId(User $responsible, array $data): ?int
    {
        if (($data['execution_mode'] ?? null) === 'live' && ($data['access_type'] ?? null) === 'free') {
            return null;
        }

        return $responsible->id;
    }

    private function storeStoreAirtimes(Program $program, array $data): void
    {
        if (! empty($data['airtimes']) && $data['execution_mode'] === 'live') {
            $program->programAirtimes()->createMany(collect($data['airtimes']));
        }
    }

    private function storeStoreSchedules(Program $program, User $user, array $data): void
    {
        if (empty($data['schedules']) || $data['execution_mode'] === 'live') {
            return;
        }

        $schedules = collect($data['schedules']);
        $this->storeEnsureSchedulesCanBeScheduled($schedules);

        foreach ($schedules as $schedule) {
            $recurrenceType = $schedule['recurrence_type'] ?? 'date';

            $program->schedules()->create([
                'user_id' => $user->id,
                'action' => $schedule['action'] ?? 'start_program',
                'recurrence_type' => $recurrenceType,
                'day_of_week' => $recurrenceType === 'weekly' ? ($schedule['day_of_week'] ?? null) : null,
                'start_time' => $recurrenceType === 'weekly' ? ($schedule['start_time'] ?? null) : null,
                'end_time' => $recurrenceType === 'weekly' ? ($schedule['end_time'] ?? null) : null,
                'scheduled_at' => $recurrenceType === 'date' && ! empty($schedule['scheduled_at'])
                    ? Carbon::parse($schedule['scheduled_at'])->format('Y-m-d H:i:s')
                    : null,
            ]);
        }
    }

    private function storeClearOtherDefaultAutoDjPrograms(Program $program): void
    {
        Program::where('id', '!=', $program->id)
            ->where('is_default_auto_dj', true)
            ->update(['is_default_auto_dj' => false]);
    }

    private function normalizeScheduledTimes($schedules)
    {
        return $schedules
            ->filter(fn ($schedule) => ($schedule['recurrence_type'] ?? 'date') === 'date')
            ->pluck('scheduled_at')
            ->filter()
            ->map(fn ($value) => Carbon::parse($value)->format('Y-m-d H:i:s'))
            ->values();
    }

    private function storeEnsureSchedulesCanBeScheduled($schedules): void
    {
        $scheduledTimes = $this->normalizeScheduledTimes($schedules);

        if ($scheduledTimes->duplicates()->isNotEmpty()) {
            throw new DomainException('Existe agendamento duplicados, verifique os horários informados.');
        }

        if ($scheduledTimes->isEmpty()) {
            return;
        }

        $hasConflict = ProgramSchedule::pendingExecution()
            ->whereIn('action', ['start_program', 'finish_program'])
            ->whereIn('scheduled_at', $scheduledTimes->all())
            ->exists();

        if ($hasConflict) {
            throw new DomainException('Este horário já está ocupado por outro agendamento');
        }
    }

    public function update(Program $program, User $user, User $responsible, array $data, ?UploadedFile $image = null): Program
    {
        $program = DB::transaction(function () use ($program, $user, $responsible, $data, $image) {
            $this->updateUpdateProgram($program, $responsible, $data, $image);

            if ($program->is_default_auto_dj) {
                $this->updateClearOtherDefaultAutoDjPrograms($program);
            }

            $this->updateClearUnavailableExecutionData($program);
            $this->updateSyncExecutionData($program, $user, $data);

            return $program;
        });

        return $program;
    }

    private function updateUpdateProgram(Program $program, User $responsible, array $data, ?UploadedFile $image = null): void
    {
        $program->fill([
            'user_id' => $this->resolveProgramHostId($responsible, $data),
            'name' => $data['name'],
            'image' => $this->image->store('programs', $image, $program->image),
            'access_type' => $data['execution_mode'] === 'auto_dj' ? null : $data['access_type'],
            'execution_mode' => $data['execution_mode'],
            'is_default_auto_dj' => filter_var($data['is_default_auto_dj'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'phrases' => $data['phrases'] ?? [],
        ]);

        if ($program->isDirty()) {
            $program->save();
        }
    }

    private function updateClearUnavailableExecutionData(Program $program): void
    {
        if ($program->execution_mode === 'live') {
            $program->schedules()->whereIn('action', ['start_program', 'finish_program'])->delete();

            return;
        }

        $program->programAirtimes()->delete();
    }

    private function updateSyncExecutionData(Program $program, User $user, array $data): void
    {
        if ($program->execution_mode === 'live') {
            $this->updateSyncAirtimes($program, $data);

            return;
        }

        $this->updateSyncSchedules($program, $user, $data);
    }

    private function updateSyncAirtimes(Program $program, array $data): void
    {
        $airtimes = collect($data['airtimes'] ?? []);

        $uuids = $airtimes->pluck('uuid')->filter()->toArray();
        $program->programAirtimes()->whereNotIn('uuid', $uuids)->delete();

        foreach ($airtimes as $schedule) {
            $program->programAirtimes()->updateOrCreate(
                ['uuid' => $schedule['uuid'] ?? null],
                [
                    'day' => $schedule['day'],
                    'hour' => $schedule['hour'],
                ]
            );
        }
    }

    private function updateSyncSchedules(Program $program, User $user, array $data): void
    {
        $schedules = collect($data['schedules'] ?? []);
        $uuids = $schedules->pluck('uuid')->filter()->toArray();

        $this->updateEnsureSchedulesCanBeScheduled($schedules, $uuids);

        $program->schedules()
            ->whereIn('action', ['start_program', 'finish_program'])
            ->whereNotIn('uuid', $uuids)
            ->delete();

        foreach ($schedules as $schedule) {
            $recurrenceType = $schedule['recurrence_type'] ?? 'date';

            $payload = [
                'user_id' => $user->id,
                'action' => $schedule['action'] ?? 'start_program',
                'recurrence_type' => $recurrenceType,
                'day_of_week' => $recurrenceType === 'weekly' ? ($schedule['day_of_week'] ?? null) : null,
                'start_time' => $recurrenceType === 'weekly' ? ($schedule['start_time'] ?? null) : null,
                'end_time' => $recurrenceType === 'weekly' ? ($schedule['end_time'] ?? null) : null,
                'scheduled_at' => $recurrenceType === 'date' && ! empty($schedule['scheduled_at'])
                    ? Carbon::parse($schedule['scheduled_at'])->format('Y-m-d H:i:s')
                    : null,
            ];

            if (! empty($schedule['uuid'])) {
                $program->schedules()->where('uuid', $schedule['uuid'])->update($payload);
                continue;
            }

            $program->schedules()->create($payload);
        }
    }

    private function updateClearOtherDefaultAutoDjPrograms(Program $program): void
    {
        Program::where('id', '!=', $program->id)
            ->where('is_default_auto_dj', true)
            ->update(['is_default_auto_dj' => false]);
    }

    private function updateEnsureSchedulesCanBeScheduled($schedules, array $ignoredUuids = []): void
    {
        $scheduledTimes = $this->normalizeScheduledTimes($schedules);

        if ($scheduledTimes->duplicates()->isNotEmpty()) {
            throw new DomainException('Este horário foi informado mais de uma vez.');
        }

        if ($scheduledTimes->isEmpty()) {
            return;
        }

        $hasConflict = ProgramSchedule::pendingExecution()
            ->whereIn('action', ['start_program', 'finish_program'])
            ->whereIn('scheduled_at', $scheduledTimes->all())
            ->when($ignoredUuids, fn ($query) => $query->whereNotIn('uuid', $ignoredUuids))
            ->exists();

        if ($hasConflict) {
            throw new DomainException('Este horário já está ocupado por outro agendamento.');
        }
    }

    public function filter(array $filters = []): Collection|LengthAwarePaginator
    {
        $query = Program::query()
            ->when(
                array_key_exists('active', $filters),
                fn (Builder $query) => $query->where('is_active', $filters['active'])
            )
            ->when(
                $filters['available_for_locution'] ?? null,
                fn (Builder $query, $user) => $query->availableForLocution($user)
            )
            ->when(
                $filters['execution_mode'] ?? null,
                fn (Builder $query, string $executionMode) => $query->where('execution_mode', $executionMode)
            )
            ->when(
                $filters['public_schedule'] ?? false,
                fn (Builder $query) => $query->where(function (Builder $query) {
                    $query->where('access_type', 'private')
                        ->whereHas('programAirtimes');
                })
            )
            ->when(
                $filters['with'] ?? null,
                fn (Builder $query, array|string $relations) => $query->with($relations)
            )
            ->when(
                $filters['search'] ?? null,
                fn (Builder $query, string $search) => $query->whereLike('name', '%'.trim($search).'%')
            )
            ->orderBy(
                $filters['order_by'] ?? 'id',
                $filters['order_direction'] ?? 'desc'
            )
            ->when(
                $filters['limit'] ?? null,
                fn (Builder $query, int $limit) => $query->limit($limit)
            );

        return $query->when(
            $filters['paginate'] ?? null,
            fn (Builder $query, int $perPage) => $query->paginate($perPage)->withQueryString(),
            fn (Builder $query) => $query->get()
        );
    }}
