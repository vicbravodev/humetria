<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Conversations: the WhatsApp chats the staff holds with whoever asked for a demo. Platform data, with no tenant: one
 * conversation per phone, its messages and the staff's own notice preferences.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // The last demo request it was opened from; name and company are copied to list and search without joins.
            $table->foreignUuid('demo_request_id')->constrained();
            $table->string('contact_name');
            $table->string('company');
            $table->string('phone')->unique();
            // Meta may answer with an id other than the number, outside Mexico.
            $table->string('wa_id')->nullable()->index();
            $table->timestampTz('last_inbound_at')->nullable();
            $table->timestampTz('last_message_at')->index();
            $table->unsignedInteger('unread_count')->default(0);
            $table->boolean('awaiting_reply')->default(false);
            $table->timestampTz('closed_at')->nullable();
            $table->unsignedSmallInteger('unanswered_templates')->default(0);
            $table->timestampTz('last_template_at')->nullable();
            $table->timestampTz('team_notified_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE conversations
                ADD CONSTRAINT conversations_phone_e164 CHECK (phone ~ '^\+[1-9][0-9]{6,14}$'),
                ADD CONSTRAINT conversations_unread_count_not_negative CHECK (unread_count >= 0),
                ADD CONSTRAINT conversations_unanswered_templates_not_negative CHECK (unanswered_templates >= 0)
            SQL);

        Schema::create('conversation_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('direction');
            $table->string('type');
            $table->text('body')->nullable();
            $table->string('template')->nullable();
            $table->string('provider_message_id')->nullable()->unique();
            $table->string('status');
            // Each send of the message, the first one and every retry: the callback id names it, so a late status of an earlier send is ignored.
            $table->unsignedSmallInteger('attempt')->default(1);
            $table->string('failure_cause')->nullable();
            $table->boolean('automatic')->default(false);
            $table->foreignId('sent_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_disk')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('file_mime')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('media_id')->nullable();
            $table->string('download_status')->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampsTz();

            $table->index(['conversation_id', 'occurred_at']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE conversation_messages
                ADD CONSTRAINT conversation_messages_direction_valid CHECK (direction IN ('inbound', 'outbound')),
                ADD CONSTRAINT conversation_messages_type_valid CHECK (type IN ('text', 'template', 'image', 'document', 'audio', 'video', 'button', 'unsupported')),
                ADD CONSTRAINT conversation_messages_status_valid CHECK (status IN ('pending', 'sent', 'delivered', 'read', 'failed')),
                ADD CONSTRAINT conversation_messages_download_status_valid CHECK (download_status IN ('pending', 'downloaded', 'failed')),
                ADD CONSTRAINT conversation_messages_file_size_not_negative CHECK (file_size >= 0),
                ADD CONSTRAINT conversation_messages_attempt_positive CHECK (attempt >= 1)
            SQL);

        Schema::create('staff_notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('email')->default(true);
            $table->boolean('browser')->default(true);
            $table->boolean('whatsapp')->default(false);
            $table->string('whatsapp_phone')->nullable();
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE staff_notification_preferences
                ADD CONSTRAINT staff_notification_preferences_whatsapp_phone_e164 CHECK (whatsapp_phone ~ '^\+[1-9][0-9]{6,14}$'),
                ADD CONSTRAINT staff_notification_preferences_whatsapp_needs_phone CHECK (NOT whatsapp OR whatsapp_phone IS NOT NULL)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_notification_preferences');
        Schema::dropIfExists('conversation_messages');
        Schema::dropIfExists('conversations');
    }
};
