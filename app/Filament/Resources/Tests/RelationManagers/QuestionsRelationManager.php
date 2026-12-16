<?php

namespace App\Filament\Resources\Tests\RelationManagers;

use App\Filament\Resources\Questions\QuestionFormData;
use App\Filament\Resources\Questions\Schemas\QuestionForm;
use App\Models\Question;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class QuestionsRelationManager extends RelationManager
{
    protected static string $relationship = 'questions';

    protected static ?string $title = 'Questions';

    public function form(Schema $schema): Schema
    {
        return $schema->components(QuestionForm::components(includeTestSelect: false));
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('question_text')
            ->columns([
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
                    ->numeric(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->headerActions([
                CreateAction::make()
                    ->label('Add question')
                    ->mutateDataUsing(fn (array $data) => QuestionFormData::toStorage($data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data) => QuestionFormData::fromRecord($data))
                    ->mutateDataUsing(fn (array $data) => QuestionFormData::toStorage($data)),
                ReplicateAction::make()
                    ->label('Duplicate')
                    ->excludeAttributes(['sort_order'])
                    ->beforeReplicaSaved(function (Question $replica) {
                        $replica->sort_order = (int) Question::where('test_id', $replica->test_id)->max('sort_order') + 1;
                    }),
                DeleteAction::make()
                    ->before(function (DeleteAction $action) {
                        $test = $this->getOwnerRecord();
                        if ($test->isPublished() && $test->questions()->count() <= 1) {
                            Notification::make()
                                ->title('Cannot delete the last question of a published test')
                                ->body('Set the test to Draft first, or add another question.')
                                ->danger()
                                ->send();
                            $action->halt();
                        }
                    }),
            ]);
    }
}
