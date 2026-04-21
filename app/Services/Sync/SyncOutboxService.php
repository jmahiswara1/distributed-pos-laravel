<?php

namespace App\Services\Sync;

use App\Enums\SyncStatus;
use App\Models\Branch;
use App\Models\SyncFailure;
use App\Models\SyncOutbox;
use Illuminate\Support\Carbon;
use Throwable;

class SyncOutboxService
{
    public function queue(Branch $branch, string $entityType, string $entityUuid, array $payload, string $action = 'upsert'): SyncOutbox
    {
        $record = SyncOutbox::query()
            ->where('branch_id', $branch->id)
            ->where('entity_type', $entityType)
            ->where('entity_uuid', $entityUuid)
            ->whereIn('status', [SyncStatus::Pending->value, SyncStatus::Failed->value])
            ->latest('id')
            ->first();

        if (! $record) {
            $record = new SyncOutbox();
        }

        $record->fill([
            'branch_id' => $branch->id,
            'entity_type' => $entityType,
            'entity_uuid' => $entityUuid,
            'action' => $action,
            'payload' => $payload,
            'status' => SyncStatus::Pending,
            'available_at' => now(),
            'last_error' => null,
        ]);

        if (! $record->exists) {
            $record->attempts = 0;
        }

        $record->save();

        return $record;
    }

    /**
     * @param  array<int, int>  $ids
     */
    public function markSent(array $ids): void
    {
        SyncOutbox::query()
            ->whereIn('id', $ids)
            ->update([
                'status' => SyncStatus::Sent->value,
                'synced_at' => Carbon::now(),
                'last_error' => null,
            ]);
    }

    public function markFailure(SyncOutbox $outbox, Throwable|string $error, ?string $code = null): void
    {
        $message = $error instanceof Throwable ? $error->getMessage() : $error;
        $errorCode = $code ?: ($error instanceof Throwable ? (string) $error->getCode() : null);

        $outbox->forceFill([
            'status' => SyncStatus::Failed,
            'attempts' => $outbox->attempts + 1,
            'last_attempt_at' => now(),
            'last_error' => $message,
        ])->save();

        SyncFailure::query()->create([
            'branch_id' => $outbox->branch_id,
            'sync_outbox_id' => $outbox->id,
            'entity_type' => $outbox->entity_type,
            'entity_uuid' => $outbox->entity_uuid,
            'error_code' => $errorCode,
            'error_message' => $message,
            'payload' => $outbox->payload,
            'failed_at' => now(),
        ]);
    }
}
