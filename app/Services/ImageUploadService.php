<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ImageUploadService
{
    /**
     * @param  array<string, mixed>  $attributes  Validated model attributes.
     */
    public function save(Model $model, array $attributes, ?UploadedFile $image, string $column, string $directory): void
    {
        if ($image === null) {
            $this->persist($model, $attributes);

            return;
        }

        $connection = $model->getConnection();
        $path = $image->store($directory, 'public');

        if ($path === false) {
            throw new RuntimeException('The uploaded image could not be stored.');
        }

        try {
            [$record, $previousPath] = $connection->transaction(function () use ($model, $attributes, $column, $path): array {
                $record = $model->exists
                    ? $model->newQuery()->lockForUpdate()->findOrFail($model->getKey())
                    : clone $model;
                $previousPath = $record->getAttribute($column);

                $this->persist($record, [...$attributes, $column => $path]);

                return [$record, $previousPath];
            }, attempts: 3);
        } catch (Throwable $exception) {
            $this->delete($path, $directory);

            throw $exception;
        }

        $connection->afterRollBack(fn () => $this->delete($path, $directory));

        $model->setRawAttributes($record->getAttributes(), sync: true);
        $model->exists = $record->exists;
        $model->wasRecentlyCreated = $record->wasRecentlyCreated;

        if ($previousPath !== null && $previousPath !== $path) {
            $connection->afterCommit(fn () => $this->delete($previousPath, $directory));
        }
    }

    public function delete(?string $path, string $directory): void
    {
        if ($path === null || dirname($path) !== $directory) {
            return;
        }

        try {
            if (! Storage::disk('public')->delete($path)) {
                report(new RuntimeException('The previous image file could not be deleted.'));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function persist(Model $model, array $attributes): void
    {
        if (! $model->forceFill($attributes)->save()) {
            throw new RuntimeException('The image record could not be saved.');
        }
    }
}
