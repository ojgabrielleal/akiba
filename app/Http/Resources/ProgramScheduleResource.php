<?php

namespace App\Http\Resources;

use App\Http\Resources\User\UserResource;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProgramScheduleResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'action' => $this->action,
            'recurrence_type' => $this->recurrence_type ?? 'date',
            'day_of_week' => $this->day_of_week,
            'start_time' => $this->start_time ? substr($this->start_time, 0, 5) : null,
            'end_time' => $this->end_time ? substr($this->end_time, 0, 5) : null,
            'scheduled_at' => $this->formatScheduledAt(),
            'status' => $this->status,
            'user' => UserResource::make($this->user)->format('summary'),
        ];
    }

    private function formatScheduledAt(): ?string
    {
        return $this->scheduled_at?->setTimezone('America/Sao_Paulo')->format('Y-m-d\TH:i');
    }
}
