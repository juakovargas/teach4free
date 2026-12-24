<?php

use App\Models\TeacherProfile;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('teacher_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('teacher_profiles', 'verification_status')) {
                $table->string('verification_status')->default(TeacherProfile::VERIFICATION_NOT_REQUESTED)->index()->after('is_verified');
            }

            if (! Schema::hasColumn('teacher_profiles', 'verification_requested_at')) {
                $table->timestamp('verification_requested_at')->nullable()->after('verification_status');
            }

            if (! Schema::hasColumn('teacher_profiles', 'verification_reviewed_at')) {
                $table->timestamp('verification_reviewed_at')->nullable()->after('verification_requested_at');
            }

            if (! Schema::hasColumn('teacher_profiles', 'verification_reviewed_by')) {
                $table->foreignId('verification_reviewed_by')->nullable()->after('verification_reviewed_at')->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('teacher_profiles', 'verification_rejected_reason')) {
                $table->text('verification_rejected_reason')->nullable()->after('verification_reviewed_by');
            }

            if (! Schema::hasColumn('teacher_profiles', 'verification_admin_notes')) {
                $table->text('verification_admin_notes')->nullable()->after('verification_rejected_reason');
            }

            if (! Schema::hasColumn('teacher_profiles', 'verification_public_note')) {
                $table->text('verification_public_note')->nullable()->after('verification_admin_notes');
            }

            if (! Schema::hasColumn('teacher_profiles', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('verification_public_note');
            }
        });

        if (! Schema::hasTable('teacher_verification_requests')) {
            Schema::create('teacher_verification_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('teacher_profile_id')->constrained('teacher_profiles')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('status')->default(TeacherProfile::VERIFICATION_PENDING)->index();
                $table->text('request_message')->nullable();
                $table->text('teaching_experience_summary')->nullable();
                $table->boolean('free_teaching_agreement')->default(false);
                $table->boolean('no_payment_agreement')->default(false);
                $table->boolean('accurate_information_agreement')->default(false);
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->text('admin_notes')->nullable();
                $table->text('public_note')->nullable();
                $table->timestamps();

                $table->index(['teacher_profile_id', 'status']);
                $table->index(['user_id', 'status']);
            });
        }

        DB::table('teacher_profiles')
            ->where('is_verified', true)
            ->update([
                'verification_status' => TeacherProfile::VERIFICATION_APPROVED,
                'verified_at' => DB::raw('COALESCE(verified_at, updated_at)'),
            ]);

        DB::table('teacher_profiles')
            ->where('is_verified', false)
            ->whereNull('verification_status')
            ->update(['verification_status' => TeacherProfile::VERIFICATION_NOT_REQUESTED]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teacher_verification_requests');

        Schema::table('teacher_profiles', function (Blueprint $table) {
            foreach ([
                'verified_at',
                'verification_public_note',
                'verification_admin_notes',
                'verification_rejected_reason',
                'verification_reviewed_by',
                'verification_reviewed_at',
                'verification_requested_at',
                'verification_status',
            ] as $column) {
                if (Schema::hasColumn('teacher_profiles', $column)) {
                    if ($column === 'verification_reviewed_by') {
                        $table->dropConstrainedForeignId($column);

                        continue;
                    }

                    $table->dropColumn($column);
                }
            }
        });
    }
};
