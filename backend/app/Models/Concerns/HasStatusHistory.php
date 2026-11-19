<?php

namespace App\Models\Concerns;

use App\Services\StatusHistoryRecorder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

trait HasStatusHistory
{
    protected static function bootHasStatusHistory(): void
    {
        static::updated(function (Model $model): void {
            if (! $model->wasChanged('status') || ! Schema::hasTable('status_histories')) {
                return;
            }

            $previous = $model->getPrevious()['status'] ?? null;
            $current = $model->getAttribute('status');
            $previous = $previous instanceof \BackedEnum ? $previous->value : $previous;
            $current = $current instanceof \BackedEnum ? $current->value : (string) $current;

            app(StatusHistoryRecorder::class)->record($model, $previous, $current);
        });
    }
}
