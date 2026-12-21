<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema, DB};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('identities', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('email')->unique();
            $t->timestamps();
        });
        Schema::table('accounts', function (Blueprint $t) {
            $t->dropUnique(['email']);
            $t->foreignUuid('identity_id')->nullable()->constrained('identities')->restrictOnDelete();
            $t->text('mfa_secret')->nullable();
            $t->boolean('mfa_enabled')->default(false);
            $t->string('locale')->default('fr');
        });
        DB::statement("CREATE UNIQUE INDEX accounts_admin_email_unique ON accounts (email) WHERE role IN ('COMPANY_ADMIN','HR','SUPER_ADMIN') AND email IS NOT NULL");
        Schema::table('organizations', function (Blueprint $t) {
            $t->boolean('notifications_enabled')->default(true);
            $t->unsignedInteger('retention_days')->default(730);
        });
        Schema::table('flow_credentials', function (Blueprint $t) {
            $t->unsignedInteger('version')->default(1);
        });
        Schema::table('invitations', function (Blueprint $t) {
            $t->string('provider_ref')->nullable();
            $t->timestamp('delivered_at')->nullable();
        });
        Schema::table('attendance_days', function (Blueprint $t) {
            $t->json('planned_windows')->nullable();
            $t->unsignedInteger('revision')->default(0);
        });
        Schema::table('plans', function (Blueprint $t) {
            $t->json('features')->nullable();
            $t->unsignedInteger('version')->default(1);
        });
        Schema::table('subscriptions', function (Blueprint $t) {
            $t->string('external_ref')->nullable();
        });
        Schema::create('role_permissions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations');
            $t->foreignUuid('account_id')->constrained('accounts');
            $t->json('permissions');
            $t->timestamps();
            $t->unique(['org_id', 'account_id']);
        });
        Schema::create('outbox_jobs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations');
            $t->foreignUuid('invitation_id')->constrained('invitations');
            $t->string('status')->default('PENDING');
            $t->unsignedInteger('attempts')->default(0);
            $t->timestamp('available_at');
            $t->timestamp('locked_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'available_at']);
        });
        Schema::create('payment_intents', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations');
            $t->foreignUuid('plan_id')->constrained('plans');
            $t->string('status')->default('PENDING');
            $t->unsignedBigInteger('amount');
            $t->string('currency', 3);
            $t->json('plan_snapshot');
            $t->string('provider_ref')->nullable();
            $t->text('checkout_url')->nullable();
            $t->timestamps();
        });
        Schema::create('webhook_receipts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('provider');
            $t->string('event_id');
            $t->timestamps();
            $t->unique(['provider', 'event_id']);
        });
        Schema::create('plan_versions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('plan_id')->constrained('plans');
            $t->unsignedInteger('version');
            $t->json('snapshot');
            $t->timestamps();
            $t->unique(['plan_id', 'version']);
        });
        Schema::create('roadmap_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('title');
            $t->text('description');
            $t->string('status');
            $t->string('priority');
            $t->date('target_date')->nullable();
            $t->timestamps();
        });
        Schema::create('platform_settings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('key')->unique();
            $t->json('value');
            $t->timestamps();
        });
        Schema::create('ticket_replies', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations');
            $t->foreignUuid('ticket_id')->constrained('support_tickets');
            $t->foreignUuid('account_id')->constrained('accounts');
            $t->text('message');
            $t->timestamps();
        });
        Schema::create('export_jobs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations');
            $t->foreignUuid('account_id')->constrained('accounts');
            $t->string('format');
            $t->json('filters');
            $t->string('status')->default('PENDING');
            $t->foreignUuid('export_id')->nullable()->constrained('exports');
            $t->unsignedInteger('attempts')->default(0);
            $t->timestamps();
        });
        Schema::create('credential_history', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organizations');
            $t->foreignUuid('account_id')->constrained('accounts');
            $t->unsignedInteger('version');
            $t->string('reason');
            $t->timestamps();
        });
        if (DB::getDriverName() === 'pgsql') {
            foreach (['accounts', 'departments', 'sites', 'qr_stations', 'schedule_templates', 'attendance_days', 'corrections', 'invitations', 'support_tickets', 'exports'] as $table) Schema::table($table, fn(Blueprint $t) => $t->unique(['org_id', 'id']));
            $pairs = ['accounts' => ['department_id' => 'departments'], 'flow_credentials' => ['account_id' => 'accounts'], 'member_sites' => ['account_id' => 'accounts', 'site_id' => 'sites'], 'invitations' => ['account_id' => 'accounts'], 'schedule_assignments' => ['template_id' => 'schedule_templates'], 'schedule_overrides' => ['account_id' => 'accounts'], 'qr_stations' => ['site_id' => 'sites'], 'attendance_days' => ['account_id' => 'accounts', 'site_id' => 'sites', 'template_id' => 'schedule_templates'], 'attendance_events' => ['account_id' => 'accounts', 'site_id' => 'sites', 'station_id' => 'qr_stations', 'day_id' => 'attendance_days'], 'corrections' => ['account_id' => 'accounts', 'day_id' => 'attendance_days', 'reviewer_id' => 'accounts'], 'attendance_adjustments' => ['day_id' => 'attendance_days', 'correction_id' => 'corrections', 'actor_id' => 'accounts'], 'notifications' => ['account_id' => 'accounts'], 'exports' => ['account_id' => 'accounts'], 'role_permissions' => ['account_id' => 'accounts'], 'outbox_jobs' => ['invitation_id' => 'invitations'], 'ticket_replies' => ['ticket_id' => 'support_tickets'], 'export_jobs' => ['account_id' => 'accounts', 'export_id' => 'exports'], 'credential_history' => ['account_id' => 'accounts']];
            foreach ($pairs as $table => $refs) foreach ($refs as $field => $parent) Schema::table($table, fn(Blueprint $t) => $t->foreign(['org_id', $field], 'fk_org_' . $table . '_' . $field)->references(['org_id', 'id'])->on($parent)->restrictOnDelete());
        }
    }
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') throw new RuntimeException('Use a reviewed forward migration for rollback of tenant constraints.');
        foreach (['credential_history', 'export_jobs', 'ticket_replies', 'platform_settings', 'roadmap_items', 'plan_versions', 'webhook_receipts', 'payment_intents', 'outbox_jobs', 'role_permissions'] as $table) Schema::dropIfExists($table);
        DB::statement('DROP INDEX accounts_admin_email_unique');
        Schema::table('accounts', function (Blueprint $t) {
            $t->dropConstrainedForeignId('identity_id');
            $t->dropColumn(['mfa_secret', 'mfa_enabled', 'locale']);
            $t->unique('email');
        });
        Schema::dropIfExists('identities');
        foreach (['organizations' => ['notifications_enabled', 'retention_days'], 'flow_credentials' => ['version'], 'invitations' => ['provider_ref', 'delivered_at'], 'attendance_days' => ['planned_windows', 'revision'], 'plans' => ['features', 'version'], 'subscriptions' => ['external_ref']] as $table => $cols) Schema::table($table, fn(Blueprint $t) => $t->dropColumn($cols));
    }
};
