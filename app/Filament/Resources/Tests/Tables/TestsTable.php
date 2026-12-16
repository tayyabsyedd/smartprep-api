<?php

namespace App\Filament\Resources\Tests\Tables;

use App\Models\Test;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('module')->withCount('questions'))
            ->columns([
                TextColumn::make('module.name')
                    ->label('Module')
                    ->sortable(),
                TextColumn::make('title')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('kind')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'mock' ? 'Mock exam' : 'Practice'),
                TextColumn::make('questions_count')
                    ->label('Questions')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('total_marks')
                    ->label('Total marks')
                    ->state(fn (Test $record) => $record->totalMarks())
                    ->numeric(),
                TextColumn::make('access')
                    ->label('Access')
                    ->state(fn (Test $record) => $record->is_free
                        ? 'Free'
                        : 'PKR '.number_format((float) $record->price))
                    ->badge()
                    ->color(fn (Test $record) => $record->is_free ? 'success' : 'warning'),
                TextColumn::make('duration_minutes')
                    ->label('Minutes')
                    ->numeric()
                    ->placeholder('Untimed')
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => $state === 'published' ? 'success' : 'gray')
                    ->sortable(),
            ])
            ->defaultSort('module_id')
            ->recordActions([
                EditAction::make()->label('Edit / Questions'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
