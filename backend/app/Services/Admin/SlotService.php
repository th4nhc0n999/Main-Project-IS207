<?php

namespace App\Services\Admin;

use App\Enums\AuditEvent;
use App\Http\Requests\Admin\SlotRequest;
use App\Models\Slot;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class SlotService
{
    public function list(array $filters = []): Collection
    {
        $query = Slot::with('specialty');

        if (! empty($filters['owner_type'])) {
            $query->where('owner_type', $filters['owner_type']);
        }
        if (! empty($filters['owner_id'])) {
            $query->where('owner_id', $filters['owner_id']);
        }
        if (! empty($filters['work_date'])) {
            $query->whereDate('work_date', $filters['work_date']);
        }
        if (! empty($filters['from_date'])) {
            $query->whereDate('work_date', '>=', $filters['from_date']);
        }
        if (! empty($filters['to_date'])) {
            $query->whereDate('work_date', '<=', $filters['to_date']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->orderBy('work_date')->orderBy('start_time')->get();
    }

    public function find(int $id): Slot
    {
        return Slot::findOrFail($id);
    }

    public function create(array $data): Slot
    {
        $data = $this->validated($data);
        $data['capacity'] = $data['capacity'] ?? 1;
        $data['booked_count'] = 0;
        $data['status'] = $data['status'] ?? 'available';

        return DB::transaction(function () use ($data) {
            $slot = Slot::create($data);
            $this->audit($slot, 'created');

            return $slot;
        });
    }

    public function createBatch(array $payload): Collection
    {
        $slots = new Collection;
        $items = $payload['slots'] ?? $payload;

        DB::transaction(function () use ($items, &$slots) {
            foreach ($items as $item) {
                if (is_array($item)) {
                    $slots->push($this->create($item));
                }
            }
        });

        return $slots;
    }

    public function update(int $id, array $data): Slot
    {
        return DB::transaction(function () use ($id, $data) {
            $slot = Slot::query()->lockForUpdate()->findOrFail($id);
            if ($slot->booked_count > 0) {
                throw new InvalidArgumentException('Không thể sửa slot đang giữ chỗ hoặc đã tiếp nhận.');
            }
            $slot->update($this->validated($data));
            $this->audit($slot, 'updated');

            return $slot;
        });
    }

    public function delete(int $id): void
    {
        DB::transaction(function () use ($id) {
            $slot = Slot::query()->lockForUpdate()->findOrFail($id);
            if ($slot->booked_count > 0) {
                throw new InvalidArgumentException('Không thể xóa khung giờ đã có người đặt.');
            }
            $this->audit($slot, 'deleted');
            $slot->delete();
        });
    }

    public function toggleBlock(int $id): Slot
    {
        return DB::transaction(function () use ($id) {
            $slot = Slot::query()->lockForUpdate()->findOrFail($id);
            $slot->status = $slot->status === 'blocked' ? ($slot->booked_count >= $slot->capacity ? 'full' : 'available') : 'blocked';
            $slot->save();
            $this->audit($slot, 'toggled');

            return $slot;
        });
    }

    private function validated(array $data): array
    {
        $rules = (new SlotRequest)->rules();
        $data = Validator::make($data, $rules)->validate();
        $table = $data['owner_type'] === 'doctor' ? 'doctors' : 'hospitals';
        $owner = DB::table($table)->where('id', $data['owner_id'])->whereNull('deleted_at')->first();
        if (! $owner) {
            throw new InvalidArgumentException('Chủ slot không tồn tại.');
        }
        if ($table === 'doctors') {
            $start = CarbonImmutable::parse($data['work_date'].' '.$data['start_time']);
            $end = CarbonImmutable::parse($data['work_date'].' '.$data['end_time']);
            if ((int) $data['specialty_id'] !== (int) $owner->specialty_id || (int) ($data['capacity'] ?? 1) !== 1 || $start->diffInMinutes($end, false) !== 30.0) {
                throw new InvalidArgumentException('Slot bác sĩ phải đúng chuyên khoa, sức chứa 1 và dài 30 phút.');
            }
        }

        return $data;
    }

    private function audit(Slot $slot, string $event): void
    {
        app(AuditLogger::class)->log(AuditEvent::AU_19,
            'slot', $slot->id, auth()->user(), ['event' => $event, 'capacity' => $slot->capacity, 'status' => $slot->status]);
    }
}
