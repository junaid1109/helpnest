<?php

namespace App\Enums;

enum TicketEvent: string
{
    case Created = 'created';
    case Updated = 'updated';
    case StatusChanged = 'status_changed';
    case Assigned = 'assigned';
    case Unassigned = 'unassigned';
    case SlaBreached = 'sla_breached';
}
