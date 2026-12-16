<?php

namespace App\Filament\Resources\Questions;

use App\Models\Question;

/**
 * Translates between the client-friendly question form (repeaters and
 * correct-answer pickers) and the storage format the engine expects:
 * options = JSON array of strings, correct_options = JSON array of
 * option indices (or acceptable answer strings for text_input).
 */
class QuestionFormData
{
    public const TYPES = [
        'mcq' => 'Multiple choice (one answer)',
        'true_false' => 'True / False / Not Given',
        'matching' => 'Matching (headings / letters)',
        'multi_select' => 'Choose TWO / THREE (multiple answers)',
        'text_input' => 'Typed answer (sentence completion)',
        'prompt' => 'Writing / Speaking prompt (model answer)',
    ];

    public static function typeLabel(?string $qtype): string
    {
        return self::TYPES[$qtype] ?? (string) $qtype;
    }

    /** Form state -> database columns. */
    public static function toStorage(array $data): array
    {
        $qtype = $data['qtype'] ?? 'mcq';
        $options = self::repeaterStrings($data['options_list'] ?? []);

        $correct = match ($qtype) {
            'mcq', 'matching' => isset($data['correct_index']) && $data['correct_index'] !== ''
                ? [(int) $data['correct_index']] : [],
            'true_false' => isset($data['correct_tf']) && $data['correct_tf'] !== ''
                ? [(int) $data['correct_tf']] : [],
            'multi_select' => array_values(array_map('intval', $data['correct_indices'] ?? [])),
            'text_input' => self::repeaterStrings($data['accepted_answers'] ?? []),
            default => [],
        };

        if ($qtype === 'true_false') {
            $options = ['TRUE', 'FALSE', 'NOT GIVEN'];
        }
        if (in_array($qtype, ['text_input', 'prompt'], true)) {
            $options = [];
        }

        $storage = [
            'qtype' => $qtype,
            'question_text' => $data['question_text'] ?? '',
            'instructions' => $data['instructions'] ?? null,
            'passage_text' => $data['passage_text'] ?? null,
            'image_path' => $data['image_path'] ?? null,
            'options' => $options,
            'correct_options' => $correct,
            'explanation' => $data['explanation'] ?? null,
            'marks' => isset($data['marks']) && $data['marks'] !== ''
                ? (int) $data['marks']
                : ($qtype === 'prompt' ? 0 : 1),
            'word_limit' => $qtype === 'text_input' && filled($data['word_limit'] ?? null)
                ? (int) $data['word_limit'] : null,
            'sort_order' => filled($data['sort_order'] ?? null) ? (int) $data['sort_order'] : 0,
        ];

        if (array_key_exists('test_id', $data)) {
            $storage['test_id'] = $data['test_id'];
        }

        return $storage;
    }

    /** Database record -> form state (for edit screens). */
    public static function fromRecord(array $data): array
    {
        $qtype = $data['qtype'] ?? 'mcq';
        $correct = $data['correct_options'] ?? [];

        $data['options_list'] = in_array($qtype, ['mcq', 'matching', 'multi_select'], true)
            ? self::toRepeaterItems($data['options'] ?? []) : [];
        $data['correct_index'] = in_array($qtype, ['mcq', 'matching'], true)
            ? ($correct[0] ?? null) : null;
        $data['correct_tf'] = $qtype === 'true_false' ? ($correct[0] ?? null) : null;
        $data['correct_indices'] = $qtype === 'multi_select'
            ? array_values(array_map('intval', $correct)) : [];
        $data['accepted_answers'] = $qtype === 'text_input'
            ? self::toRepeaterItems($correct) : [];

        unset($data['options'], $data['correct_options']);

        return $data;
    }

    /** Repeater items may be strings or ['text' => string] rows. */
    public static function repeaterStrings(array $items): array
    {
        return array_values(array_filter(
            array_map(
                fn ($v) => trim((string) (is_array($v) ? (is_array($v['text'] ?? null) ? ($v['text']['text'] ?? '') : ($v['text'] ?? reset($v) ?: '')) : $v)),
                $items
            ),
            fn ($v) => $v !== ''
        ));
    }

    /** Simple repeaters fill from a flat list of strings. */
    public static function toRepeaterItems(array $values): array
    {
        return self::repeaterStrings($values);
    }

    public static function fromQuestion(Question $question): array
    {
        return self::fromRecord($question->attributesToArray());
    }
}
