<?php

namespace App\Filament\Resources\Tests\Pages;

use App\Filament\Resources\Tests\TestResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;

class CreateTest extends CreateRecord
{
    protected static string $resource = TestResource::class;

    protected function beforeCreate(): void
    {
        if (($this->data['status'] ?? 'draft') === 'published') {
            throw ValidationException::withMessages([
                'data.status' => 'A new test has no questions yet. Save it as Draft, add questions, then publish.',
            ]);
        }
    }
}
