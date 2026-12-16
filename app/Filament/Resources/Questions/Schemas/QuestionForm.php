<?php

namespace App\Filament\Resources\Questions\Schemas;

use App\Filament\Resources\Questions\QuestionFormData;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class QuestionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components(self::components(includeTestSelect: true));
    }

    /**
     * Shared by the standalone Questions resource and the Questions
     * relation manager inside a test (where test_id is already known).
     */
    public static function components(bool $includeTestSelect = false): array
    {
        $choiceTypes = ['mcq', 'matching', 'multi_select'];

        $optionChoices = function (Get $get): array {
            $options = QuestionFormData::repeaterStrings($get('options_list') ?? []);

            $choices = [];
            foreach ($options as $i => $text) {
                $choices[$i] = chr(65 + $i).'. '.$text;
            }

            return $choices;
        };

        return array_filter([
            $includeTestSelect
                ? Select::make('test_id')
                    ->label('Test')
                    ->relationship('test', 'title')
                    ->searchable()
                    ->preload()
                    ->required()
                : null,

            Select::make('qtype')
                ->label('Question type')
                ->options(QuestionFormData::TYPES)
                ->required()
                ->default('mcq')
                ->live(),

            Textarea::make('instructions')
                ->label('Section instructions (optional)')
                ->helperText('e.g. "Questions 1–10. Complete the notes below. Write NO MORE THAN TWO WORDS." Put it on the first question of the section.')
                ->rows(2)
                ->columnSpanFull(),

            Textarea::make('question_text')
                ->label(fn (Get $get) => $get('qtype') === 'prompt' ? 'Prompt' : 'Question')
                ->required()
                ->rows(3)
                ->columnSpanFull(),

            Textarea::make('passage_text')
                ->label('Reading passage (optional)')
                ->helperText('Paste the passage on the first question of its section.')
                ->rows(6)
                ->columnSpanFull()
                ->visible(fn (Get $get) => $get('qtype') !== 'prompt'),

            FileUpload::make('image_path')
                ->label('Image (map / diagram, optional)')
                ->disk('public')
                ->directory('question-images')
                ->image()
                ->maxSize(10240)
                ->columnSpanFull(),

            Repeater::make('options_list')
                ->label(fn (Get $get) => $get('qtype') === 'matching'
                    ? 'Headings / options to match'
                    : 'Answer options')
                ->simple(
                    TextInput::make('text')
                        ->required()
                        ->placeholder('Option text')
                )
                ->minItems(2)
                ->defaultItems(4)
                ->addActionLabel('Add option')
                ->reorderable()
                ->live()
                ->visible(fn (Get $get) => in_array($get('qtype'), $choiceTypes, true))
                ->required(fn (Get $get) => in_array($get('qtype'), $choiceTypes, true))
                ->columnSpanFull(),

            Select::make('correct_index')
                ->label('Correct answer')
                ->options($optionChoices)
                ->visible(fn (Get $get) => in_array($get('qtype'), ['mcq', 'matching'], true))
                ->required(fn (Get $get) => in_array($get('qtype'), ['mcq', 'matching'], true)),

            Select::make('correct_tf')
                ->label('Correct answer')
                ->options([0 => 'TRUE', 1 => 'FALSE', 2 => 'NOT GIVEN'])
                ->visible(fn (Get $get) => $get('qtype') === 'true_false')
                ->required(fn (Get $get) => $get('qtype') === 'true_false'),

            Select::make('correct_indices')
                ->label('Correct answers (tick all that are correct)')
                ->helperText('Choose TWO / THREE: each correct answer scores 1 mark. Set Marks to the number of correct answers.')
                ->options($optionChoices)
                ->multiple()
                ->visible(fn (Get $get) => $get('qtype') === 'multi_select')
                ->required(fn (Get $get) => $get('qtype') === 'multi_select')
                ->columnSpanFull(),

            Repeater::make('accepted_answers')
                ->label('Accepted answers')
                ->helperText('Add every acceptable spelling/variant. Spelling must match exactly (case is ignored).')
                ->simple(
                    TextInput::make('text')
                        ->required()
                        ->placeholder('Accepted answer')
                )
                ->minItems(1)
                ->defaultItems(1)
                ->addActionLabel('Add accepted answer')
                ->visible(fn (Get $get) => $get('qtype') === 'text_input')
                ->required(fn (Get $get) => $get('qtype') === 'text_input')
                ->columnSpanFull(),

            TextInput::make('word_limit')
                ->label('Word limit (optional)')
                ->helperText('e.g. 2 for "NO MORE THAN TWO WORDS".')
                ->numeric()
                ->minValue(1)
                ->visible(fn (Get $get) => $get('qtype') === 'text_input'),

            Textarea::make('explanation')
                ->label(fn (Get $get) => $get('qtype') === 'prompt'
                    ? 'Model answer'
                    : 'Explanation (shown after submit, optional)')
                ->required(fn (Get $get) => $get('qtype') === 'prompt')
                ->rows(4)
                ->columnSpanFull(),

            TextInput::make('marks')
                ->label('Marks')
                ->numeric()
                ->minValue(0)
                ->default(1)
                ->helperText('Prompt questions are not auto-scored — leave 0.'),

            TextInput::make('sort_order')
                ->label('Order')
                ->numeric()
                ->helperText('Leave blank to add at the end. Drag rows in the list to reorder.'),
        ]);
    }
}
