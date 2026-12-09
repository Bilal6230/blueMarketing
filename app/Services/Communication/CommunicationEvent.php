<?php

namespace App\Services\Communication;

enum CommunicationEvent: string
{
    // Initial assignment or a newly generated recurring occurrence only.
    case TaskAssigned = 'task.assigned';
}
