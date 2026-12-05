<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Roadmap v3, J1: who did what on the staff side. A row names the staff member and the action,
     * and at most a code or team number as the subject: never a teen's name or contact details.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // null: run from the server console
            $table->string('action', 40)->index();
            $table->string('subject', 40)->nullable(); // a code (T-014), "team 3", or a file name
            $table->json('meta')->nullable(); // short, fixed details such as which settings changed
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
