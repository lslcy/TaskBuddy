<?php

namespace App;

enum DeviceOperationalState: string
{
    case Starting = 'starting';
    case Idle = 'idle';
    case Busy = 'busy';
    case Fault = 'fault';
    case Maintenance = 'maintenance';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
