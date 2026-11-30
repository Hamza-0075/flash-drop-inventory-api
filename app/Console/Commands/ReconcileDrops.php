<?php

namespace App\Console\Commands;

use App\Models\Drop;
use App\Models\Reservation;
use App\Services\DropStockProjection;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\DB;

#[Signature('drops:reconcile {--dry-run : Preview changes without modifying data} {--force : Do not wait for the reconciliation lock}')]
#[Description('Reconcile drop stock against reservations')]
class ReconcileDrops extends Command
{
    public function handle(DropStockProjection $stockProjection): int
    {
        $lock = cache()->lock('drops:reconcile', 300);

        try {
            if ($this->option('force')) {
                if (! $lock->get()) {
                    $this->error('Another reconciliation process is already running.');

                    return self::FAILURE;
                }
            } else {
                $lock->block(5);
            }
        } catch (LockTimeoutException) {
            $this->error('Could not acquire the reconciliation lock.');

            return self::FAILURE;
        }

        try {
            $changes = [];

            foreach (Drop::query()->orderBy('uuid')->get() as $drop) {
                $stockProjection->withStockLock($drop, function () use (
                    $drop,
                    $stockProjection,
                    &$changes
                ) {
                    $reconcile = function (bool $updateExpired = false) use ($drop): array {
                        $lockedDrop = Drop::query()
                            ->where('uuid', $drop->uuid)
                            ->lockForUpdate()
                            ->firstOrFail();

                        if ($updateExpired) {
                            Reservation::query()
                                ->where('drop_uuid', $drop->uuid)
                                ->where('status', 'pending')
                                ->where('expires_at', '<=', now())
                                ->update([
                                    'status' => 'expired',
                                ]);
                        }

                        $confirmedStock = Reservation::query()
                            ->where('drop_uuid', $drop->uuid)
                            ->where('status', 'confirmed')
                            ->sum('quantity');

                        $pendingStock = Reservation::query()
                            ->where('drop_uuid', $drop->uuid)
                            ->where('status', 'pending')
                            ->where('expires_at', '>', now())
                            ->sum('quantity');

                        $expectedStock = max(
                            0,
                            $lockedDrop->total_stock - $confirmedStock - $pendingStock
                        );

                        return [
                            'uuid' => $lockedDrop->uuid,
                            'current' => (int) $lockedDrop->available_stock,
                            'expected' => $expectedStock,
                        ];
                    };
                    if ($this->option('dry-run')) {
                        $change = DB::transaction(
                            fn() => $reconcile()
                        );
                    } else {
                        $change = DB::transaction(function () use ($reconcile, $drop) {
                            $change = $reconcile(updateExpired: true);

                            Drop::query()
                                ->where('uuid', $drop->uuid)
                                ->update([
                                    'available_stock' => $change['expected'],
                                ]);

                            return $change;
                        });
                    }

                    if (! $this->option('dry-run')) {
                        $freshDrop = Drop::query()->findOrFail($drop->uuid);

                        try {
                            $stockProjection->syncFromDatabase($freshDrop);
                        } catch (\Throwable $exception) {
                            report($exception);

                            try {
                                $stockProjection->invalidate($freshDrop);
                            } catch (\Throwable $invalidationException) {
                                report($invalidationException);
                                throw $invalidationException;
                            }
                        }
                    }

                    if ($change['current'] !== $change['expected']) {
                        $changes[] = $change;
                    }
                });
            }

            if (empty($changes)) {
                $this->info('All drop stocks are already consistent.');

                return self::SUCCESS;
            }

            $this->table(
                ['Drop UUID', 'Current Stock', 'Expected Stock'],
                array_map(fn($change) => [
                    $change['uuid'],
                    $change['current'],
                    $change['expected'],
                ], $changes)
            );

            if ($this->option('dry-run')) {
                $this->warn('Dry run completed. No database changes were made.');
            } else {
                $this->info(count($changes) . ' drop stock record(s) reconciled successfully.');
            }

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
