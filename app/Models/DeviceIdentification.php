<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['request_id', 'rfid_card_id', 'challenge', 'expires_at'])]
#[Hidden(['challenge', 'rfid_card_id'])]
class DeviceIdentification extends Model
{
    public const COLLECTION_TOKEN_RULE = 'regex:/\Atb_collection_[0-9a-f]{64}\z/';

    /** @return array{token: string, student_id: int, boot_id: string}|null */
    public function collectionAuthorization(): ?array
    {
        try {
            $authorization = json_decode($this->challenge, true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($authorization)
            || ! is_string($authorization['token'] ?? null)
            || ! is_int($authorization['student_id'] ?? null)
            || ! is_string($authorization['boot_id'] ?? null)) {
            return null;
        }

        return $authorization;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['challenge' => 'encrypted', 'expires_at' => 'immutable_datetime', 'invalidated_at' => 'immutable_datetime'];
    }
}
