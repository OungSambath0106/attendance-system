<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('leave_date_cancellations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('leave_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('cancelled_by')->constrained('users')->restrictOnDelete();
            $table->date('leave_date');
            $table->text('reason');
            $table->timestamp('created_at');
            $table->unique(['leave_request_id', 'leave_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_date_cancellations');
    }
};
