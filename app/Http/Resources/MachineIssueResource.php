<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A problem reported on a machine.
 */
class MachineIssueResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'machine_id' => $this->machine_id,
            'description' => $this->description,
            'severity' => $this->severity,
            'status' => $this->status,
            'resolution_note' => $this->resolution_note,
            'reported_by' => $this->reported_by,
            'resolved_by' => $this->resolved_by,
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'machine' => MachineResource::make($this->whenLoaded('machine')),
            'reporter' => UserResource::make($this->whenLoaded('reporter')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
