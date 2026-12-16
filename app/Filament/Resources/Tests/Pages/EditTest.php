<?php

namespace App\Filament\Resources\Tests\Pages;

use App\Filament\Resources\Tests\TestResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

class EditTest extends EditRecord
{
    protected static string $resource = TestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function beforeSave(): void
    {
        if (($this->data['status'] ?? 'draft') === 'published') {
            $errors = $this->getRecord()->publishErrors();

            if ($errors !== []) {
                throw ValidationException::withMessages([
                    'data.status' => implode(' ', $errors),
                ]);
            }
        }
    }
}
