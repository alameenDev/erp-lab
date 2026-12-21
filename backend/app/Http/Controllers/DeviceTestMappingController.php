<?php

namespace App\Http\Controllers;

use App\Models\{DeviceTestMapping, LabDevice};
use App\Services\{AccountAccess, BiolineBc230, GenruiFa50};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeviceTestMappingController extends Controller
{
    private function device(Request $request, int $id, bool $lock = false): LabDevice
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo('devices edit'), 403);
        $query = LabDevice::query();
        if ($user->role_id != 1) {
            $query->where('lab_id_fk', app(AccountAccess::class)->tenantId($user));
        }
        $device = ($lock ? $query->lockForUpdate() : $query)->findOrFail($id);
        if ($device->bridgeSettings()['adapter'] === BiolineBc230::ADAPTER) {
            BiolineBc230::authorizeDevice($device);
        } else {
            GenruiFa50::authorizeDevice($device);
        }
        return $device;
    }

    public function index(Request $request, int $id)
    {
        $device = $this->device($request, $id);
        $tests = DeviceTestMapping::catalog($device)->orderBy('name')->get(['id','name','shortcut','unit','interface_code']);
        $bc = $device->bridgeSettings()['adapter'] === BiolineBc230::ADAPTER;
        if ($bc) {
            foreach ($tests as $test) $test->unit = DeviceTestMapping::bcUnit((string) $test->unit);
        }
        $rows = DeviceTestMapping::sources($device)->values()->map(fn ($row) => [
            'key'=>$row->source_key, 'name'=>$row->source_name, 'code'=>$bc ? $row->source_name : DeviceTestMapping::code($row->source_name),
            'unit'=>$row->unit, 'test_id'=>$row->test_id, 'last_seen_at'=>$row->last_seen_at,
        ]);
        return response()->json(compact('rows', 'tests') + ['model'=>$bc ? 'Bioline BC 230 Plus' : 'Genrui FA50']);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'key'=>'required|string|size:64', 'test_id'=>'present|nullable|integer|min:1',
            'previous_id'=>'present|nullable|integer|min:1',
        ]);
        return DB::transaction(function () use ($request, $id, $data) {
            $device = $this->device($request, $id, true);
            $row = DeviceTestMapping::sources($device)->get($data['key']);
            abort_unless($row, 422, 'التحليل غير موجود في هذا الجهاز.');
            abort_if((int) $row->test_id !== (int) $data['previous_id'], 409, 'تغيّر الربط. حدّث القائمة قبل الحفظ.');
            if ($data['test_id'] !== null) {
                $test = DeviceTestMapping::catalog($device)->lockForUpdate()->find($data['test_id']);
                $unit = trim((string) $test?->unit);
                if ($device->bridgeSettings()['adapter'] === BiolineBc230::ADAPTER) $unit = DeviceTestMapping::bcUnit($unit);
                abort_unless($test && $row->unit !== '' && $unit === $row->unit,
                    422, 'اختر تحليلاً رقمياً من المختبر بنفس وحدة الجهاز.');
                abort_if(DeviceTestMapping::where('device_id', $id)->where('test_id', $test->id)
                    ->where('source_key', '!=', $row->source_key)->exists(), 409, 'تحليل النظام مربوط بفحص آخر في هذا الجهاز.');
            }
            $old = $row->toArray();
            $row->test_id = $data['test_id'];
            $row->save();
            ActivityLogController::updateActivity('ربط تحليل جهاز #'.$device->id.': '.$row->source_name, $old, $row);
            return response()->json(['test_id'=>$row->test_id]);
        });
    }
}
