<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Question extends Model
{
    protected $fillable = [
        'test_id',
        'qtype',
        'question_text',
        'instructions',
        'passage_text',
        'image_path',
        'options',
        'correct_options',
        'explanation',
        'marks',
        'word_limit',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'correct_options' => 'array',
            'marks' => 'integer',
            'word_limit' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Question $question) {
            if (empty($question->sort_order)) {
                $question->sort_order = (int) static::where('test_id', $question->test_id)->max('sort_order') + 1;
            }
            if ($question->marks === null) {
                $question->marks = $question->qtype === 'prompt' ? 0 : 1;
            }
            $question->options ??= [];
            $question->correct_options ??= [];
        });
    }

    /**
     * Prompt questions (Writing/Speaking) are not auto-scored, so they
     * need a model answer in explanation instead of correct_options.
     */
    public function hasCorrectAnswer(): bool
    {
        if ($this->qtype === 'prompt') {
            return filled($this->explanation);
        }

        $correct = $this->correct_options ?? [];

        if ($correct === []) {
            return false;
        }

        if ($this->qtype === 'text_input') {
            return collect($correct)->contains(fn ($v) => filled(trim((string) $v)));
        }

        $options = $this->options ?? [];

        return collect($correct)->every(
            fn ($i) => is_numeric($i) && array_key_exists((int) $i, $options)
        );
    }

    public function test()
    {
        return $this->belongsTo(Test::class);
    }

    public function attemptAnswers()
    {
        return $this->hasMany(AttemptAnswer::class);
    }
}
