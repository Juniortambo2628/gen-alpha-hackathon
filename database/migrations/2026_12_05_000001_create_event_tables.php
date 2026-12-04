<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->json('settings');
            $table->timestamps();
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('stream', 16); // protect | participate
            $table->timestamps();
            $table->unique(['event_id', 'number']);
        });

        Schema::create('registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('role', 32); // teen | mentor | child_officer_lawyer | judge
            $table->string('status', 32)->default('pending_consent'); // pending_consent | confirmed | checked_in | withdrawn
            $table->string('code', 16)->unique();
            $table->string('qr_token', 64)->nullable()->unique();
            // Teen fields (first name only; no surname, no school)
            $table->text('first_name')->nullable(); // encrypted at rest
            $table->unsignedTinyInteger('age')->nullable();
            $table->string('county', 64)->nullable();
            $table->string('joining_mode', 16)->nullable(); // in_person | county_site
            $table->boolean('kca_rep')->default(false);
            $table->text('access_needs')->nullable(); // encrypted at rest
            // Adult fields
            $table->string('full_name')->nullable();
            $table->string('organisation')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->boolean('briefing_ack')->default(false);
            $table->boolean('conduct_ack')->default(false);
            $table->boolean('cleared')->default(false); // adult cleared to work with teams
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamps();
            $table->index(['event_id', 'role', 'status']);
        });

        Schema::create('guardians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('name'); // encrypted at rest
            $table->text('phone'); // encrypted at rest, normalised to +254
            $table->string('consent_status', 16)->default('pending'); // pending | given | declined
            $table->timestamp('consent_at')->nullable();
            $table->string('photo_preference', 16)->nullable(); // no_photos | group_only | ok
            $table->boolean('day0_booked')->default(false);
            $table->timestamps();
        });

        Schema::create('consent_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guardian_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('clause', 32);
            $table->string('colour', 8); // green | amber | red
            $table->string('reason', 280)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['team_id', 'clause']);
        });

        Schema::create('declaration_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('text', 280);
            $table->boolean('approved')->default(false);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // the judge
            $table->json('criteria'); // {alignment: 1-5, ...}
            $table->decimal('total', 5, 1);
            $table->string('comment', 280)->nullable();
            $table->timestamps();
            $table->unique(['team_id', 'user_id']);
        });

        Schema::create('outbound_messages', function (Blueprint $table) {
            $table->id();
            $table->string('driver', 32);
            $table->text('to'); // encrypted at rest
            $table->text('body'); // encrypted at rest
            $table->string('status', 16)->default('queued'); // queued | sent | logged | failed
            $table->string('purpose', 32)->nullable();
            $table->foreignId('registration_id')->nullable()->constrained()->nullOnDelete();
            $table->text('provider_response')->nullable();
            $table->timestamps();
        });

        Schema::create('site_contents', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['site_contents', 'outbound_messages', 'scores', 'declaration_lines', 'ratings', 'consent_tokens', 'guardians', 'registrations', 'teams', 'events'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
