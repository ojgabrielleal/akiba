<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProgramSchedule extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'uuid',
        'user_id',
        'program_id',
        'action',
        'recurrence_type',
        'day_of_week',
        'start_time',
        'end_time',
        'scheduled_at',
        'status',
    ];

    protected $casts = [
        'day_of_week' => 'integer',
        'scheduled_at' => 'datetime',
    ];

    protected $hidden = [
        'user_id',
        'program_id',
    ];

    /**
     * Determine the columns that should receive a unique identifier.
     *
     * This method specifies that the 'uuid' column should be automatically
     * generated as a sortable, unique identifier when the model is created.
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * Query scopes for this model.
     *
     * These methods define reusable query filters that can be
     * applied to Eloquent queries (e.g., pendingExecution()).
     */
    #[Scope]
    protected function pendingExecution(Builder $query): void
    {
        $query->where('status', 'pending');
    }

    #[Scope]
    protected function weekly(Builder $query): void
    {
        $query->where('recurrence_type', 'weekly');
    }

    /**
     * Define the relationships between this model and other models.
     *
     * Use these methods to access related data via Eloquent relationships
     * (hasOne, hasMany, belongsTo, belongsToMany, etc.).
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function program()
    {
        return $this->belongsTo(Program::class, 'program_id');
    }
}
