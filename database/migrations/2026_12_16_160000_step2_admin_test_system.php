<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 2 — client-usable admin test system.
 *
 * Additive only:
 *  - tests.audio_path          (Listening audio upload)
 *  - questions.instructions    (section instructions, e.g. "Questions 1-10 ...")
 *  - questions.image_path      (map / diagram upload)
 *  - questions.word_limit      (typed-answer word limit; stored now,
 *                               enforced in Step 4)
 *  - questions.qtype           + 'matching', 'prompt' (Writing/Speaking)
 *  - users.role                + 'content_manager'
 *  - attempt_answers.text_answer widened to TEXT (Writing prompt answers)
 *
 * SQLite enums are CHECK constraints, so tables are rebuilt (same pattern
 * as 2026_10_21_180000_add_text_input_support).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tests', function (Blueprint $table) {
            $table->string('audio_path')->nullable()->after('description');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->text('instructions')->nullable()->after('question_text');
            $table->string('image_path')->nullable()->after('passage_text');
            $table->unsignedInteger('word_limit')->nullable()->after('marks');
        });

        $this->alterEnum('questions', 'qtype',
            ['mcq', 'true_false', 'matching', 'multi_select', 'text_input', 'prompt'],
            'mcq');
        $this->alterEnum('users', 'role',
            ['student', 'instructor', 'content_manager', 'admin'],
            'student');

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE attempt_answers MODIFY COLUMN text_answer TEXT NULL');
        } else {
            $this->rebuildAttemptAnswers();
        }
    }

    public function down(): void
    {
        // Map new values back before shrinking the enums.
        DB::table('questions')->where('qtype', 'matching')->update(['qtype' => 'mcq']);
        DB::table('questions')->where('qtype', 'prompt')->update(['qtype' => 'text_input']);
        DB::table('users')->where('role', 'content_manager')->update(['role' => 'student']);

        $this->alterEnum('questions', 'qtype',
            ['mcq', 'true_false', 'multi_select', 'text_input'], 'mcq');
        $this->alterEnum('users', 'role',
            ['student', 'instructor', 'admin'], 'student');

        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn(['instructions', 'image_path', 'word_limit']);
        });
        Schema::table('tests', function (Blueprint $table) {
            $table->dropColumn('audio_path');
        });
    }

    protected function alterEnum(string $table, string $column, array $values, string $default): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            $list = "'".implode("','", $values)."'";
            DB::statement("ALTER TABLE {$table} MODIFY COLUMN {$column} ENUM({$list}) NOT NULL DEFAULT '{$default}'");

            return;
        }

        if ($driver !== 'sqlite') {
            return;
        }

        if ($table === 'questions') {
            $this->rebuildQuestions($values);
        } elseif ($table === 'users') {
            $this->rebuildUsers($values);
        }
    }

    protected function rebuildQuestions(array $types): void
    {
        Schema::disableForeignKeyConstraints();

        Schema::create('questions_new', function (Blueprint $table) use ($types) {
            $table->id();
            $table->foreignId('test_id')->constrained()->cascadeOnDelete();
            $table->enum('qtype', $types)->default('mcq');
            $table->text('question_text');
            $table->text('instructions')->nullable();
            $table->text('passage_text')->nullable();
            $table->string('image_path')->nullable();
            $table->json('options');
            $table->json('correct_options');
            $table->text('explanation')->nullable();
            $table->unsignedInteger('marks')->default(1);
            $table->unsignedInteger('word_limit')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        DB::statement('INSERT INTO questions_new
            (id, test_id, qtype, question_text, instructions, passage_text, image_path,
             options, correct_options, explanation, marks, word_limit, sort_order,
             created_at, updated_at)
            SELECT id, test_id, qtype, question_text, instructions, passage_text, image_path,
             options, correct_options, explanation, marks, word_limit, sort_order,
             created_at, updated_at
            FROM questions');

        Schema::drop('questions');
        Schema::rename('questions_new', 'questions');

        Schema::enableForeignKeyConstraints();
    }

    protected function rebuildUsers(array $roles): void
    {
        Schema::disableForeignKeyConstraints();

        Schema::create('users_new', function (Blueprint $table) use ($roles) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('remember_token')->nullable();
            $table->timestamps();
            $table->string('phone')->unique()->nullable();
            $table->enum('role', $roles)->default('student');
            $table->boolean('is_enrolled')->default(false);
            $table->string('enrollment_id')->nullable();
            $table->string('fcm_token')->nullable();
        });

        DB::statement('INSERT INTO users_new
            (id, name, email, email_verified_at, password, remember_token,
             created_at, updated_at, phone, role, is_enrolled, enrollment_id, fcm_token)
            SELECT id, name, email, email_verified_at, password, remember_token,
             created_at, updated_at, phone, role, is_enrolled, enrollment_id, fcm_token
            FROM users');

        Schema::drop('users');
        Schema::rename('users_new', 'users');

        Schema::enableForeignKeyConstraints();
    }

    protected function rebuildAttemptAnswers(): void
    {
        Schema::disableForeignKeyConstraints();

        Schema::create('attempt_answers_new', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained('test_attempts')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->json('selected');
            $table->text('text_answer')->nullable();
            $table->boolean('is_correct')->default(false);
            $table->unsignedInteger('time_spent_seconds')->default(0);
            $table->timestamps();
            $table->unique(['attempt_id', 'question_id']);
        });

        DB::statement('INSERT INTO attempt_answers_new
            (id, attempt_id, question_id, selected, text_answer, is_correct,
             time_spent_seconds, created_at, updated_at)
            SELECT id, attempt_id, question_id, selected, text_answer, is_correct,
             time_spent_seconds, created_at, updated_at
            FROM attempt_answers');

        Schema::drop('attempt_answers');
        Schema::rename('attempt_answers_new', 'attempt_answers');

        Schema::enableForeignKeyConstraints();
    }
};
