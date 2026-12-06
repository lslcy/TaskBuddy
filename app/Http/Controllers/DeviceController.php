<?php

namespace App\Http\Controllers;

use App\DeviceOperationalState;
use App\Exceptions\DeviceApiException;
use App\Models\DeviceIdentification;
use App\Models\DispenserDevice;
use App\Services\DispenserDevices;
use App\Services\RfidUid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class DeviceController extends Controller
{
    public function health(Request $request): JsonResponse
    {
        $device = $this->device($request);

        return response()->json([
            'api_version' => 'v1',
            'server_time' => now('UTC')->toISOString(),
            'device_identifier' => $device->identifier,
            'authenticated' => true,
            'commissioned' => $device->is_commissioned,
            'capabilities' => [
                'heartbeat' => true,
                'rfid_identification' => true,
                'student_authorization' => true,
                'physical_actuation' => false,
            ],
        ]);
    }

    public function heartbeat(Request $request, DispenserDevices $devices): JsonResponse
    {
        $input = $this->validateJson($request, [
            'firmware_version' => ['required', 'string', 'regex:/\A[0-9]{1,5}\.[0-9]{1,5}\.[0-9]{1,5}(?:[-+][0-9A-Za-z.-]{1,24})?\z/'],
            'boot_id' => ['required', 'uuid'],
            'operational_state' => ['required', Rule::enum(DeviceOperationalState::class)],
            'diagnostics' => ['sometimes', 'array:uptime_seconds,wifi_rssi_dbm,free_heap_bytes'],
            'diagnostics.uptime_seconds' => ['sometimes', 'integer:strict', 'between:0,4294967295'],
            'diagnostics.wifi_rssi_dbm' => ['sometimes', 'integer:strict', 'between:-127,0'],
            'diagnostics.free_heap_bytes' => ['sometimes', 'integer:strict', 'between:0,16777216'],
        ]);
        $input['boot_id'] = strtolower($input['boot_id']);
        $device = $devices->heartbeat($this->device($request), $input);

        return response()->json([
            'received' => true,
            'last_seen_at' => $device->last_seen_at->toISOString(),
        ]);
    }

    public function scan(Request $request, DispenserDevices $devices, RfidUid $uids): JsonResponse
    {
        $input = $this->validateJson($request, [
            'uid' => ['required', 'string', 'max:40'],
            'request_id' => ['required', 'uuid'],
            'boot_id' => ['required', 'uuid'],
        ]);
        $uid = $uids->normalize($input['uid']);
        if ($uid === null) {
            throw ValidationException::withMessages(['uid' => 'Use a 4-, 7-, or 10-byte hexadecimal RFID UID.']);
        }

        $identification = $devices->authorizeScan(
            $this->device($request), $uid, strtolower($input['request_id']), strtolower($input['boot_id']),
        );

        return response()->json([
            'status' => 'authorized',
            'request_id' => $identification->request_id,
            'collection_authorization' => $identification->collectionAuthorization()['token'],
            'expires_at' => $identification->expires_at->toISOString(),
        ]);
    }

    public function cancelCollection(Request $request, DispenserDevices $devices): JsonResponse
    {
        $input = $this->validateJson($request, [
            'request_id' => ['required', 'uuid'],
            'collection_authorization' => ['bail', 'required', 'string', DeviceIdentification::COLLECTION_TOKEN_RULE],
        ]);
        $devices->cancelCollection($this->device($request), strtolower($input['request_id']), $input['collection_authorization']);

        return response()->json(['status' => 'cancelled', 'request_id' => strtolower($input['request_id'])]);
    }

    private function device(Request $request): DispenserDevice
    {
        return $request->attributes->get(DispenserDevice::class);
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function validateJson(Request $request, array $rules): array
    {
        if (! $request->isJson()) {
            throw new DeviceApiException(415, 'json_required', 'Send an application/json request body.');
        }

        return Validator::make($request->json()->all(), $rules)->validate();
    }
}
