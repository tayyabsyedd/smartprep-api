<?php

namespace App\Services;

use App\Models\Test;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Decides whether a user may attempt a test.
 *
 * Free-test rule (client voice note 2026-12-17, BRD per-module):
 *  - 2 distinct free tests per module for logged-in non-enrolled
 *    students; 5 distinct free tests total per module for enrolled.
 *  - Tests marked is_free are free for every logged-in student
 *    always, with unlimited retakes, even beyond the cap.
 *  - Retaking a test already attempted is unlimited and never
 *    consumes more allowance.
 *  - Purchased/entitled tests are always accessible.
 *
 * Access paths (in order):
 *  - 'free'        - the test is marked is_free
 *  - 'entitlement' - the user holds a live entitlement (purchase/grant)
 *  - 'retake'      - the user already submitted an attempt of this test
 *  - 'quota'       - the user still has free-test allowance left
 *
 * Submitted attempts via 'free'/'quota' (and retakes of those) are
 * marked test_attempts.used_free_quota; distinct marked tests per
 * module are what the cap counts (User::freeTestsUsed).
 */
class AccessService
{
    public function accessVia(User $user, Test $test): ?string
    {
        if ($test->is_free) {
            return 'free';
        }

        if ($user->canAccess(Test::class, $test->id)) {
            return 'entitlement';
        }

        if ($user->hasSubmittedAttempt($test)) {
            return 'retake';
        }

        if ($user->freeTestsRemaining($test->module) > 0) {
            return 'quota';
        }

        return null;
    }

    /**
     * Returns the access path, or throws the standard 403 paywall payload.
     */
    public function ensureCanAttempt(User $user, Test $test): string
    {
        $via = $this->accessVia($user, $test);

        if ($via === null) {
            throw new HttpResponseException(response()->json([
                'error' => 'quota_exceeded',
                'message' => 'Purchase required to attempt this test.',
                'test_id' => $test->id,
            ], 403));
        }

        return $via;
    }
}
