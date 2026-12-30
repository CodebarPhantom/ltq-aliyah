<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20); // App\Enums\AttendanceStatus
            $table->foreignId('halaqoh_id')->nullable()->constrained('halaqohs')->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('source', 10); // self | admin
            $table->timestamps();

            $table->unique(['attendance_session_id', 'user_id']);
            $table->index('user_id');
            $table->index('halaqoh_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
