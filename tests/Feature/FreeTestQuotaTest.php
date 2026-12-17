<?php

namespace Tests\Feature;

use App\Models\Module;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Test;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\Payments\PaymentManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Free-test quota rule decided 2026-12-17 (client voice note + BRD):
 * per module, 2 distinct free tests for logged-in non-enrolled
 * students, 5 distinct total for enrolled; is_free tests always
 * accessible with unlimited retakes; retakes never consume more;
 * entitled tests bypass and never count; 6th distinct paid test
 * for enrolled (3rd for non-enrolled) hits the pay prompt.
 */
class FreeTestQuotaTest extends TestCase
{
    use RefreshDatabase;

    protected Subject $subject;
    protected Module $reading;
    protected Module $listening;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subject = Subject::create(['name' => 'IELTS Academic', 'slug' => 'ielts-academic']);
        $this->reading = Module::create(['subject_id' => $this->subject->id, 'name' => 'Reading Module', 'sort_order' => 2]);
        $this->listening = Module::create(['subject_id' => $this->subject->id, 'name' => 'Listening Module', 'sort_order' => 1]);
    }

    protected function makeTest(Module $module, string $title, bool $isFree): Test
    {
        $test = Test::create([
            'module_id' => $module->id,
            'title' => $title,
            'kind' => 'practice',
            'timed' => false,
            'is_free' => $isFree,
            'price' => $isFree ? null : 499.00,
            'status' => 'published',
        ]);

        Question::create([
            'test_id' => $test->id, 'qtype' => 'mcq',
            'question_text' => 'Q1', 'options' => ['A', 'B'],
            'correct_options' => [0], 'explanation' => 'A.',
            'marks' => 1, 'sort_order' => 1,
        ]);

        return $test;
    }

    protected function headers(User $user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('mobile')->plainTextToken];
    }

    /** Start + submit a test through the API (real marking path). */
    protected function attemptViaApi(User $user, Test $test): void
    {
        $attemptId = $this->postJson("/api/tests/{$test->id}/start", [], $this->headers($user))
            ->assertCreated()
            ->json('attempt_id');

        $questionId = $test->questions()->first()->id;
        $this->postJson("/api/test-attempts/{$attemptId}/submit", [
            'answers' => [['question_id' => $questionId, 'selected' => [0]]],
        ], $this->headers($user))->assertOk();
    }

    public function test_non_enrolled_cap_is_two_distinct_tests_per_module(): void
    {
        $student = User::factory()->create(['is_enrolled' => false]);
        $free1 = $this->makeTest($this->reading, 'Reading Free 1', true);
        $free2 = $this->makeTest($this->reading, 'Reading Free 2', true);
        $paid = $this->makeTest($this->reading, 'Reading Paid 1', false);

        $this->assertSame(2, $student->freeTestsRemaining($this->reading));

        $this->attemptViaApi($student, $free1);
        $this->assertSame(1, $student->fresh()->freeTestsRemaining($this->reading));

        $this->attemptViaApi($student, $free2);
        $this->assertSame(0, $student->fresh()->freeTestsRemaining($this->reading));

        // Cap reached: a new paid test is paywalled.
        $this->getJson("/api/tests/{$paid->id}", $this->headers($student))
            ->assertForbidden()
            ->assertJsonPath('error', 'quota_exceeded');
        $this->postJson("/api/tests/{$paid->id}/start", [], $this->headers($student))
            ->assertForbidden()
            ->assertJsonPath('error', 'quota_exceeded');

        // Catalog remaining_quota reflects the new counting.
        $this->getJson('/api/tests', $this->headers($student))
            ->assertOk()
            ->assertJsonPath('subjects.0.modules.1.remaining_quota', 0);
    }

    public function test_free_marked_tests_unlimited_retakes_even_beyond_cap(): void
    {
        $student = User::factory()->create(['is_enrolled' => false]);
        // Admin marks THREE tests free -- more than the cap of 2.
        $free = collect([1, 2, 3])->map(
            fn ($i) => $this->makeTest($this->reading, "Reading Free {$i}", true)
        );
        $paid = $this->makeTest($this->reading, 'Reading Paid 1', false);

        foreach ($free as $test) {
            $this->attemptViaApi($student, $test);
        }

        // Remaining floors at 0, paid test locked...
        $this->assertSame(0, $student->fresh()->freeTestsRemaining($this->reading));
        $this->getJson("/api/tests/{$paid->id}", $this->headers($student))
            ->assertForbidden()
            ->assertJsonPath('error', 'quota_exceeded');

        // ...but every free-marked test is still attemptable, retakes too.
        foreach ($free as $test) {
            $this->getJson("/api/tests/{$test->id}", $this->headers($student))
                ->assertOk()
                ->assertJsonPath('access.via', 'free');
            $this->attemptViaApi($student, $test);
        }
        $this->assertSame(0, $student->fresh()->freeTestsRemaining($this->reading));
    }

    public function test_retake_of_allowance_paid_test_is_unlimited(): void
    {
        $student = User::factory()->create(['is_enrolled' => false]);
        $paid1 = $this->makeTest($this->reading, 'Reading Paid 1', false);
        $paid2 = $this->makeTest($this->reading, 'Reading Paid 2', false);
        $paid3 = $this->makeTest($this->reading, 'Reading Paid 3', false);

        $this->attemptViaApi($student, $paid1);
        $this->attemptViaApi($student, $paid2);
        $this->assertSame(0, $student->fresh()->freeTestsRemaining($this->reading));

        // New distinct paid test locked, already-attempted ones retakable.
        $this->getJson("/api/tests/{$paid3->id}", $this->headers($student))
            ->assertForbidden();
        $this->getJson("/api/tests/{$paid1->id}", $this->headers($student))
            ->assertOk()
            ->assertJsonPath('access.via', 'retake');

        $this->attemptViaApi($student, $paid1);
        $this->attemptViaApi($student, $paid1);
        $this->assertSame(0, $student->fresh()->freeTestsRemaining($this->reading));
        $this->assertSame(2, $student->fresh()->freeTestsUsed($this->reading));
    }

    public function test_enrolled_cap_is_five_distinct_total_then_pay_prompt(): void
    {
        $student = User::factory()->create(['is_enrolled' => true]);
        $free1 = $this->makeTest($this->reading, 'Reading Free 1', true);
        $free2 = $this->makeTest($this->reading, 'Reading Free 2', true);
        $paid = collect([1, 2, 3, 4])->map(
            fn ($i) => $this->makeTest($this->reading, "Reading Paid {$i}", false)
        );

        $this->assertSame(5, $student->freeTestsRemaining($this->reading));

        // Expected setup: 2 free-marked + 3 paid distinct = 5 reached.
        $this->attemptViaApi($student, $free1);
        $this->attemptViaApi($student, $free2);
        $this->assertSame(3, $student->fresh()->freeTestsRemaining($this->reading));

        $this->attemptViaApi($student, $paid[0]);
        $this->attemptViaApi($student, $paid[1]);
        $this->attemptViaApi($student, $paid[2]);
        $this->assertSame(0, $student->fresh()->freeTestsRemaining($this->reading));

        // 6th distinct paid test: pay prompt. Retakes + free still open.
        $this->getJson("/api/tests/{$paid[3]->id}", $this->headers($student))
            ->assertForbidden()
            ->assertJsonPath('error', 'quota_exceeded');
        $this->postJson("/api/tests/{$paid[3]->id}/start", [], $this->headers($student))
            ->assertForbidden()
            ->assertJsonPath('error', 'quota_exceeded');
        $this->attemptViaApi($student, $paid[0]);
        $this->attemptViaApi($student, $free1);
    }

    public function test_allowance_is_per_module_independent(): void
    {
        $student = User::factory()->create(['is_enrolled' => false]);
        $readingFree1 = $this->makeTest($this->reading, 'Reading Free 1', true);
        $readingFree2 = $this->makeTest($this->reading, 'Reading Free 2', true);
        $listeningPaid = $this->makeTest($this->listening, 'Listening Paid 1', false);

        $this->attemptViaApi($student, $readingFree1);
        $this->attemptViaApi($student, $readingFree2);

        $this->assertSame(0, $student->fresh()->freeTestsRemaining($this->reading));
        $this->assertSame(2, $student->fresh()->freeTestsRemaining($this->listening));

        // Reading cap reached does not lock Listening.
        $this->getJson("/api/tests/{$listeningPaid->id}", $this->headers($student))
            ->assertOk()
            ->assertJsonPath('access.via', 'quota')
            ->assertJsonPath('module.free_tests_remaining', 2);
    }

    public function test_entitled_test_bypasses_and_never_consumes_allowance(): void
    {
        $student = User::factory()->create(['is_enrolled' => false]);
        $paid1 = $this->makeTest($this->reading, 'Reading Paid 1', false);
        $paid2 = $this->makeTest($this->reading, 'Reading Paid 2', false);
        $bought = $this->makeTest($this->reading, 'Reading Paid Bought', false);

        $purchase = \App\Models\Purchase::create([
            'user_id' => $student->id,
            'purchasable_type' => Test::class,
            'purchasable_id' => $bought->id,
            'amount' => 499.00,
            'payment_method' => 'bank_transfer',
        ]);
        app(PaymentManager::class)->complete($purchase);

        // Entitled attempt first: allowance untouched.
        $this->attemptViaApi($student, $bought);
        $this->assertSame(2, $student->fresh()->freeTestsRemaining($this->reading));
        $this->assertDatabaseHas('test_attempts', [
            'user_id' => $student->id,
            'test_id' => $bought->id,
            'status' => 'submitted',
            'used_free_quota' => false,
        ]);

        // Exhaust cap with two allowance tests; bought test still open.
        $this->attemptViaApi($student, $paid1);
        $this->attemptViaApi($student, $paid2);
        $this->assertSame(0, $student->fresh()->freeTestsRemaining($this->reading));
        $this->getJson("/api/tests/{$bought->id}", $this->headers($student))
            ->assertOk()
            ->assertJsonPath('access.via', 'entitlement');
        $this->attemptViaApi($student, $bought);
        $this->assertSame(2, $student->fresh()->freeTestsUsed($this->reading));
    }

    public function test_guest_catalog_quota_display_stays_two(): void
    {
        $this->makeTest($this->reading, 'Reading Free 1', true);

        // Guests browse only (cannot start); display quota stays 2.
        $this->getJson('/api/tests')
            ->assertOk()
            ->assertJsonPath('subjects.0.modules.0.remaining_quota', 2)
            ->assertJsonPath('subjects.0.modules.1.remaining_quota', 2);
    }
}
