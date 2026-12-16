<?php

namespace App\Filament\Resources\Questions\Tables;

use App\Filament\Resources\Questions\QuestionFormData;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class QuestionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('test'))
            ->columns([
                TextColumn::make('test.title')
                    ->label('Test')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('sort_order')
                    ->label('#')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('qtype')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => QuestionFormData::typeLabel($state)),
                TextColumn::make('question_text')
                    ->label('Question')
                    ->limit(90)
                    ->wrap()
                    ->searchable(),
                TextColumn::make('marks')
                    ->numeric()
                    ->sortable(),
            ])
            ->defaultSort('test_id')
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
