<?php

namespace App\Filament\Resources\Tests\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class TestForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('module_id')
                    ->label('IELTS module')
                    ->relationship(
                        'module',
                        'name',
                        fn ($query) => $query->orderBy('sort_order')
                    )
                    ->searchable()
                    ->preload()
                    ->required(),

                TextInput::make('title')
                    ->label('Test title')
                    ->placeholder('e.g. Listening Practice Test 1')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),

                Select::make('kind')
                    ->label('Test type')
                    ->options([
                        'practice' => 'Practice test',
                        'mock' => 'Mock exam',
                    ])
                    ->required()
                    ->default('practice'),

                Select::make('status')
                    ->label('Status')
                    ->options([
                        'draft' => 'Draft (students cannot see it)',
                        'published' => 'Published (students can attempt it)',
                    ])
                    ->required()
                    ->default('draft')
                    ->helperText('Save as draft first, add questions, then publish.'),

                Toggle::make('timed')
                    ->label('Timed test')
                    ->default(true)
                    ->live(),

                TextInput::make('duration_minutes')
                    ->label('Time limit (minutes)')
                    ->numeric()
                    ->minValue(1)
                    ->default(60)
                    ->visible(fn (Get $get) => (bool) $get('timed'))
                    ->required(fn (Get $get) => (bool) $get('timed')),

                Toggle::make('is_free')
                    ->label('Free test')
                    ->helperText('Free tests can be attempted without payment. Turn off to set a price.')
                    ->default(true)
                    ->live(),

                TextInput::make('price')
                    ->label('Price')
                    ->numeric()
                    ->minValue(0)
                    ->prefix('PKR')
                    ->visible(fn (Get $get) => ! $get('is_free'))
                    ->required(fn (Get $get) => ! $get('is_free')),

                Textarea::make('description')
                    ->label('Instructions / description (optional)')
                    ->rows(3)
                    ->columnSpanFull(),

                FileUpload::make('audio_path')
                    ->label('Listening audio file (optional)')
                    ->helperText('MP3 recording for Listening tests.')
                    ->disk('public')
                    ->directory('test-audio')
                    ->acceptedFileTypes(['audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav', 'audio/ogg', 'audio/mp4', 'audio/x-m4a'])
                    ->maxSize(51200)
                    ->columnSpanFull(),
            ]);
    }
}
