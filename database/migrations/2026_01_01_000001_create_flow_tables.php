<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('code')->unique();
            $t->string('name');
            $t->string('status')->default('ACTIVE');
            $t->string('locale')->default('fr');
            $t->string('timezone')->default('Africa/Douala');
            $t->string('logo_path')->nullable();
            $t->timestamps();
        });
        Schema::create('departments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->string('name');
            $t->string('status')->default('ACTIVE');
            $t->unique(['org_id', 'name']);
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('sites', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->string('name');
            $t->string('address')->nullable();
            $t->string('timezone');
            $t->string('status')->default('ACTIVE');
            $t->unique(['org_id', 'name']);
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('accounts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $t->string('role');
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->string('employee_no')->nullable();
            $t->string('category')->nullable();
            $t->string('status');
            $t->foreignUuid('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $t->unique(['org_id', 'employee_no']);
            $t->unique(['email']);
            $t->timestamps();
        });
        Schema::create('flow_credentials', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $t->string('digest')->unique();
            $t->text('ciphertext');
            $t->unique(['account_id']);
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('sessions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $t->string('token_digest')->unique();
            $t->timestamp('expires_at');
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });
        Schema::create('member_sites', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $t->foreignUuid('site_id')->constrained('sites')->restrictOnDelete();
            $t->unique(['account_id', 'site_id']);
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('invitations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $t->string('channel');
            $t->string('status');
            $t->integer('attempts')->default(0);
            $t->timestamp('sent_at')->nullable();
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('schedule_templates', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->string('name');
            $t->unsignedInteger('version')->default(1);
            $t->string('timezone');
            $t->unsignedInteger('grace_minutes')->default(0);
            $t->json('slots');
            $t->unique(['org_id', 'name', 'version']);
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('schedule_assignments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->foreignUuid('template_id')->constrained('schedule_templates')->restrictOnDelete();
            $t->string('scope');
            $t->string('target')->nullable();
            $t->date('valid_from');
            $t->date('valid_to')->nullable();
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('schedule_overrides', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $t->date('work_date');
            $t->string('type');
            $t->string('start')->nullable();
            $t->string('end')->nullable();
            $t->unsignedInteger('break_minutes')->default(0);
            $t->string('reason');
            $t->unique(['account_id', 'work_date']);
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('qr_stations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->foreignUuid('site_id')->constrained('sites')->restrictOnDelete();
            $t->string('mode');
            $t->string('status')->default('ACTIVE');
            $t->string('device_digest')->unique();
            $t->string('secret_seed');
            $t->unique(['site_id']);
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('attendance_days', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $t->foreignUuid('site_id')->constrained('sites')->restrictOnDelete();
            $t->foreignUuid('template_id')->nullable()->constrained('schedule_templates')->restrictOnDelete();
            $t->date('work_date');
            $t->timestamp('expected_start')->nullable();
            $t->timestamp('expected_end')->nullable();
            $t->unsignedInteger('break_minutes')->default(0);
            $t->unsignedInteger('grace_minutes')->default(0);
            $t->timestamp('first_in')->nullable();
            $t->timestamp('last_out')->nullable();
            $t->integer('late_minutes')->default(0);
            $t->integer('net_minutes')->nullable();
            $t->string('status');
            $t->unique(['account_id', 'work_date']);
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('attendance_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $t->foreignUuid('site_id')->constrained('sites')->restrictOnDelete();
            $t->foreignUuid('station_id')->constrained('qr_stations')->restrictOnDelete();
            $t->foreignUuid('day_id')->constrained('attendance_days')->restrictOnDelete();
            $t->string('kind');
            $t->timestamp('occurred_at');
            $t->uuid('idempotency_key');
            $t->unique(['account_id', 'idempotency_key']);
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('corrections', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $t->foreignUuid('day_id')->constrained('attendance_days')->restrictOnDelete();
            $t->json('changes');
            $t->text('reason');
            $t->string('status')->default('PENDING');
            $t->foreignUuid('reviewer_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $t->text('decision_reason')->nullable();
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('attendance_adjustments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->foreignUuid('day_id')->constrained('attendance_days')->restrictOnDelete();
            $t->foreignUuid('correction_id')->constrained('corrections')->restrictOnDelete();
            $t->json('before');
            $t->json('after');
            $t->foreignUuid('actor_id')->constrained('accounts')->restrictOnDelete();
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('plans', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('code')->unique();
            $t->string('name');
            $t->unsignedInteger('price_minor');
            $t->string('currency');
            $t->unsignedInteger('max_members');
            $t->unsignedInteger('max_sites');
            $t->boolean('dynamic');
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->foreignUuid('plan_id')->constrained('plans')->restrictOnDelete();
            $t->string('status');
            $t->timestamp('start_at');
            $t->timestamp('end_at')->nullable();
            $t->json('plan_snapshot');
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $t->foreignUuid('actor_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $t->string('action');
            $t->string('entity');
            $t->uuid('entity_id')->nullable();
            $t->timestamps();
        });
        Schema::create('product_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $t->string('event_name');
            $t->string('subject_hash')->nullable();
            $t->timestamps();
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $t->string('key');
            $t->timestamp('read_at')->nullable();
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('support_tickets', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $t->string('subject');
            $t->text('message');
            $t->string('status')->default('OPEN');
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('exports', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations')->restrictOnDelete();
            $t->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $t->string('format');
            $t->string('path');
            $t->timestamp('expires_at');
            $t->index('org_id');
            $t->timestamps();
        });
        Schema::create('contact_requests', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name');
            $t->string('email');
            $t->text('message');
            $t->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('contact_requests');
        Schema::dropIfExists('exports');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('product_events');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('attendance_adjustments');
        Schema::dropIfExists('corrections');
        Schema::dropIfExists('attendance_events');
        Schema::dropIfExists('attendance_days');
        Schema::dropIfExists('qr_stations');
        Schema::dropIfExists('schedule_overrides');
        Schema::dropIfExists('schedule_assignments');
        Schema::dropIfExists('schedule_templates');
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('member_sites');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('flow_credentials');
        Schema::dropIfExists('accounts');
        Schema::dropIfExists('sites');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('organizations');
    }
};
