<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a company decided per notice topic: whether it goes by WhatsApp and whether the person may mute it. With no row the topic
 * goes by WhatsApp and the person may mute it when the topic allows it (CompanyNoticeTopics).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_notice_topics', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('topic', 30);
            $table->boolean('whatsapp_enabled');
            $table->boolean('person_can_mute');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'topic']);
        });

        DB::statement("ALTER TABLE company_notice_topics ADD CONSTRAINT company_notice_topics_topic_known CHECK (topic IN ('attendance', 'leave', 'expenses', 'approvals', 'documents', 'survey_results', 'wellbeing', 'onboarding', 'recruitment', 'survey_invitations'))");
        DB::statement("ALTER TABLE company_notice_topics ADD CONSTRAINT company_notice_topics_mute_allowed CHECK (NOT person_can_mute OR topic IN ('attendance', 'leave', 'expenses', 'survey_results'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('company_notice_topics');
    }
};
