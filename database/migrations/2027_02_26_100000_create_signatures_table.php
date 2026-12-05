<?php

declare(strict_types=1);

use App\Modules\Signatures\Enums\SignatureMethod;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The actas of signed documents (module Signatures). Evidence: insert-only, with no updated_at and no IP address; only the
 * demo company's rows may be deleted, to reset it. The text is encrypted, and its hash (as the manifest takes it) is kept
 * beside it, so the manifest is rebuilt without decrypting. Exactly one signer (a person or an account); a badge acta keeps its
 * badge and no key answer, a key acta keeps the key's answer and a copy of its public key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signatures', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('signer_employee_id')->nullable();
            $table->unsignedBigInteger('signer_user_id')->nullable();
            $table->string('signer_name', 160);
            $table->string('kind', 60);
            $table->string('reference', 80);
            $table->string('title', 200);
            $table->text('text');
            $table->char('text_sha256', 64);
            $table->char('file_sha256', 64)->nullable();
            $table->jsonb('stroke')->nullable();
            $table->char('stroke_sha256', 64)->nullable();
            $table->char('manifest_sha256', 64);
            $table->string('method', 20);
            $table->string('key_credential_id')->nullable();
            $table->text('key_public_key')->nullable();
            $table->string('key_user_handle')->nullable();
            $table->jsonb('assertion')->nullable();
            // Where the key signed: its relying party and the origin of its answer, so the acta verifies after the domain changes.
            $table->string('key_rp_id')->nullable();
            $table->string('key_origin')->nullable();
            $table->uuid('badge_id')->nullable();
            $table->string('verification_code', 24)->unique();
            $table->timestampTz('signed_at');

            $table->index(['tenant_id', 'kind', 'reference']);
        });

        $methods = implode(', ', array_map(fn (SignatureMethod $method): string => "'{$method->value}'", SignatureMethod::cases()));
        DB::statement('ALTER TABLE signatures ADD CONSTRAINT signatures_one_signer CHECK ((signer_employee_id IS NULL) <> (signer_user_id IS NULL))');
        DB::statement('ALTER TABLE signatures ADD CONSTRAINT signatures_stroke_has_hash CHECK ((stroke IS NULL) = (stroke_sha256 IS NULL))');
        DB::statement("ALTER TABLE signatures ADD CONSTRAINT signatures_method_known CHECK (method IN ({$methods}))");
        DB::statement(<<<'SQL'
            ALTER TABLE signatures ADD CONSTRAINT signatures_evidence_matches_method CHECK (
                CASE WHEN method = 'badge'
                    THEN badge_id IS NOT NULL AND assertion IS NULL AND key_rp_id IS NULL AND key_origin IS NULL
                    ELSE badge_id IS NULL AND assertion IS NOT NULL AND key_public_key IS NOT NULL AND key_credential_id IS NOT NULL
                        AND key_rp_id IS NOT NULL AND key_origin IS NOT NULL
                END
            )
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION signatures_insert_only() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF EXISTS (SELECT 1 FROM tenants WHERE id = OLD.tenant_id AND is_demo) THEN
                        RETURN OLD;
                    END IF;
                END IF;

                RAISE EXCEPTION 'signatures is insert-only';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER signatures_no_update_delete
                BEFORE UPDATE OR DELETE ON signatures
                FOR EACH ROW EXECUTE FUNCTION signatures_insert_only();

            CREATE TRIGGER signatures_no_truncate
                BEFORE TRUNCATE ON signatures
                FOR EACH STATEMENT EXECUTE FUNCTION signatures_insert_only();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('signatures');
        DB::unprepared('DROP FUNCTION IF EXISTS signatures_insert_only()');
    }
};
