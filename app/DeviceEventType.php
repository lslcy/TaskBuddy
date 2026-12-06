<?php

namespace App;

enum DeviceEventType: string
{
    case Registered = 'registered';
    case TokenIssued = 'token_issued';
    case TokenRotated = 'token_rotated';
    case TokenRevoked = 'token_revoked';
    case Disabled = 'disabled';
    case Enabled = 'enabled';
    case HeartbeatReceived = 'heartbeat_received';
    case BootChanged = 'boot_changed';
    case ConnectionRestored = 'connection_restored';
    case StateChanged = 'state_changed';
    case FirmwareChanged = 'firmware_changed';

    public function label(): string
    {
        return match ($this) {
            self::Registered => 'Device registered',
            self::TokenIssued => 'Credential issued',
            self::TokenRotated => 'Credential rotated',
            self::TokenRevoked => 'Credential revoked',
            self::Disabled => 'Device disabled',
            self::Enabled => 'Device re-enabled',
            self::HeartbeatReceived => 'First authenticated heartbeat',
            self::BootChanged => 'Device boot session changed',
            self::ConnectionRestored => 'Heartbeat resumed',
            self::StateChanged => 'Reported state changed',
            self::FirmwareChanged => 'Reported firmware changed',
        };
    }
}
