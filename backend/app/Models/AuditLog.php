<?php

namespace App\Models;

use App\Models\Builders\AppendOnlyBuilder;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $table = 'audit_logs';

    protected $fillable = [
        'actor_id',
        'actor_type',
        'action',
        'entity_type',
        'entity_id',
        'reason',
        'changes',
        'ip_address',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function newEloquentBuilder($query)
    {
        return new AppendOnlyBuilder($query);
    }

    protected function performInsert(Builder $query)
    {
        $logger = app(AuditLogger::class);
        $this->changes = $logger->sanitizeData($this->changes ?? []);
        $this->reason = $this->reason === null ? null : $logger->sanitizeText($this->reason);

        return parent::performInsert($query);
    }

    protected function performUpdate(Builder $query)
    {
        throw new \LogicException('Audit logs are append-only.');
    }

    public function delete()
    {
        throw new \LogicException('Audit logs are append-only.');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
