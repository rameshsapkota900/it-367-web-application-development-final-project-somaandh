<?php

namespace App\Notifications;

use App\Models\MachineIssue;

/**
 * Sent to admins and the machine's assigned staff when an issue is reported.
 */
class MachineIssueReported extends LaundryNotification
{
    public function __construct(public MachineIssue $issue)
    {
        $this->issue->loadMissing('machine');
    }

    public function type(): string
    {
        return 'machine_issue_reported';
    }

    public function title(): string
    {
        return "Issue on {$this->issue->machine->machine_number}";
    }

    public function message(): string
    {
        return ucfirst($this->issue->severity)." issue reported on {$this->issue->machine->machine_number}: {$this->issue->description}";
    }

    public function data(): array
    {
        return ['issue_id' => $this->issue->id, 'machine_id' => $this->issue->machine_id, 'severity' => $this->issue->severity];
    }
}
