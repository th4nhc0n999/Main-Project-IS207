<?php

namespace App\Services\Admin;

use App\Enums\AuditEvent;
use App\Models\Slot;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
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
        $slots = collect();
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
            $slot->update($data);
            $this->audit($slot, 'updated');

            return $slot;
        });
    }

    public function delete(int $id): void
    {
        $slot = Slot::findOrFail($id);
        if ($slot->booked_count > 0) {
            throw new InvalidArgumentException('Không thể xóa khung giờ đã có người đặt.');
        }
        DB::transaction(function () use ($slot) {
            $this->audit($slot, 'deleted');
            $slot->delete();
        });
    }

    public function toggleBlock(int $id): Slot
    {
        return DB::transaction(function () use ($id) {
            $slot = Slot::query()->lockForUpdate()->findOrFail($id);
            $slot->status = $slot->status === 'blocked' ? 'available' : 'blocked';
            $slot->save();
            $this->audit($slot, 'toggled');

            return $slot;
        });
    }

    private function audit(Slot $slot, string $event): void
    {
        app(AuditLogger::class)->log(AuditEvent::AU_19,
            'slot', $slot->id, auth()->user(), ['event' => $event, 'capacity' => $slot->capacity, 'status' => $slot->status]);
    }
}
