<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Questions\QuestionFormData;
use App\Models\Module;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Test;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTestSystemTest extends TestCase
{
    use RefreshDatabase;

    protected Module $module;

    protected function setUp(): void
    {
        parent::setUp();

        $subject = Subject::create(['name' => 'IELTS Academic', 'slug' => 'ielts-academic']);
        $this->module = Module::create(['subject_id' => $subject->id, 'name' => 'Listening Module']);
    }

    protected function makeTest(array $overrides = []): Test
    {
        return Test::create(array_merge([
            'module_id' => $this->module->id,
            'title' => 'Listening Practice Test 1',
            'kind' => 'practice',
            'timed' => true,
            'duration_minutes' => 30,
            'is_free' => true,
            'status' => 'draft',
        ], $overrides));
    }

    public function test_content_manager_can_access_panel_and_content_only(): void
    {
        $cm = User::factory()->create(['role' => 'content_manager']);

        $this->actingAs($cm)->get('/admin')->assertOk();
        $this->actingAs($cm)->get('/admin/tests')->assertOk();
        $this->actingAs($cm)->get('/admin/documents')->assertOk();
        $this->actingAs($cm)->get('/admin/institute-rosters')->assertOk();
        $this->actingAs($cm)->get('/admin/modules')->assertOk();

        $this->actingAs($cm)->get('/admin/purchases')->assertForbidden();
        $this->actingAs($cm)->get('/admin/users')->assertForbidden();
        $this->actingAs($cm)->get('/admin/enrollment-requests')->assertForbidden();
        $this->actingAs($cm)->get('/admin/subjects')->assertForbidden();
        $this->actingAs($cm)->get('/admin/batches')->assertForbidden();
    }

    public function test_publish_errors_for_empty_test_and_missing_correct_answer(): void
    {
        $test = $this->makeTest();
        $this->assertNotEmpty($test->publishErrors());

        Question::create([
            'test_id' => $test->id, 'qtype' => 'mcq',
            'question_text' => 'Q1', 'options' => ['A', 'B'],
            'correct_options' => [], 'marks' => 1,
        ]);
        $this->assertStringContainsString('no correct answer', implode(' ', $test->fresh()->publishErrors()));

        $test->questions()->update(['correct_options' => [1]]);
        $this->assertSame([], $test->fresh()->publishErrors());
    }

    public function test_question_form_data_transforms_each_type(): void
    {
        $mcq = QuestionFormData::toStorage([
            'qtype' => 'mcq', 'question_text' => 'Q',
            'options_list' => [['text' => 'One'], ['text' => 'Two'], ['text' => '']], 'correct_index' => '1',
        ]);
        $this->assertSame(['One', 'Two'], $mcq['options']);
        $this->assertSame([1], $mcq['correct_options']);

        $tf = QuestionFormData::toStorage([
            'qtype' => 'true_false', 'question_text' => 'Q', 'correct_tf' => '2',
        ]);
        $this->assertSame(['TRUE', 'FALSE', 'NOT GIVEN'], $tf['options']);
        $this->assertSame([2], $tf['correct_options']);

        $multi = QuestionFormData::toStorage([
            'qtype' => 'multi_select', 'question_text' => 'Q',
            'options_list' => ['A', 'B', 'C', 'D'], 'correct_indices' => ['0', '2'],
            'marks' => 2,
        ]);
        $this->assertSame([0, 2], $multi['correct_options']);
        $this->assertSame(2, $multi['marks']);

        $text = QuestionFormData::toStorage([
            'qtype' => 'text_input', 'question_text' => 'Q ___',
            'accepted_answers' => ['July', ' july '], 'word_limit' => 2,
        ]);
        $this->assertSame([], $text['options']);
        $this->assertSame(['July', 'july'], $text['correct_options']);
        $this->assertSame(2, $text['word_limit']);

        $prompt = QuestionFormData::toStorage([
            'qtype' => 'prompt', 'question_text' => 'Write an essay',
            'explanation' => 'Model answer...',
        ]);
        $this->assertSame(0, $prompt['marks']);
        $this->assertSame([], $prompt['correct_options']);

        // Round-trip for the edit screen.
        $form = QuestionFormData::fromRecord([
            'qtype' => 'mcq', 'options' => ['One', 'Two'], 'correct_options' => [1],
        ]);
        $this->assertSame(['One', 'Two'], $form['options_list']);
        $this->assertSame(1, $form['correct_index']);
    }

    public function test_question_sort_order_auto_appends(): void
    {
        $test = $this->makeTest();

        $a = Question::create([
            'test_id' => $test->id, 'qtype' => 'mcq', 'question_text' => 'A',
            'options' => ['x', 'y'], 'correct_options' => [0],
        ]);
        $b = Question::create([
            'test_id' => $test->id, 'qtype' => 'mcq', 'question_text' => 'B',
            'options' => ['x', 'y'], 'correct_options' => [0],
        ]);

        $this->assertSame(1, $a->sort_order);
        $this->assertSame(2, $b->sort_order);
    }

    public function test_prompt_and_matching_questions_score_and_render_results(): void
    {
        $student = User::factory()->create();
        $headers = ['Authorization' => 'Bearer '.$student->createToken('mobile')->plainTextToken];
        $test = $this->makeTest(['status' => 'published']);

        $matching = Question::create([
            'test_id' => $test->id, 'qtype' => 'matching',
            'question_text' => 'Match the heading',
            'options' => ['A', 'B', 'C'], 'correct_options' => [2],
            'marks' => 1, 'sort_order' => 1,
        ]);
        $prompt = Question::create([
            'test_id' => $test->id, 'qtype' => 'prompt',
            'question_text' => 'Write about technology.',
            'options' => [], 'correct_options' => [],
            'explanation' => 'Model answer text.', 'marks' => 0, 'sort_order' => 2,
        ]);

        $attemptId = $this->postJson("/api/tests/{$test->id}/start", [], $headers)
            ->assertCreated()
            ->json('attempt_id');

        $this->postJson("/api/test-attempts/{$attemptId}/submit", [
            'answers' => [
                ['question_id' => $matching->id, 'selected' => [2]],
                ['question_id' => $prompt->id, 'selected' => [], 'text_answer' => 'My essay...'],
            ],
        ], $headers)->assertOk()->assertJsonPath('score', '1.00');

        $results = $this->getJson("/api/test-attempts/{$attemptId}/results", $headers)->assertOk();
        $questions = $results->json('questions');
        $this->assertTrue($questions[0]['is_correct']);
        $this->assertSame('My essay...', $questions[1]['text_answer']);
        $this->assertSame('Model answer text.', $questions[1]['explanation']);
        $this->assertSame(0, $questions[1]['marks_obtained']);
    }
}
