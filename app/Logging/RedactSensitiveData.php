<?php

declare(strict_types=1);

namespace App\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Replaces the value of sensitive keys, at any depth, in a log record's
 * context and extra. Survey answers must never reach a log: that would
 * break the anonymity of Guías II/III.
 */
final class RedactSensitiveData implements ProcessorInterface
{
    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            context: $this->redact($record->context),
            extra: $this->redact($record->extra),
        );
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function redact(array $data): array
    {
        $sensitiveKeys = [
            'answers',
            'authorization',
            // Clima y pulso: what a person writes, the themes drawn from it, and what a company commits to answer it.
            'comment',
            'comments',
            'cookie',
            'current_password',
            // An email address identifies a person: never log one, whatever event carries it.
            'email',
            'password',
            'password_confirmation',
            'recovery_codes',
            'remember_token',
            // A sole proprietor's RFC is a person's tax ID: personal data, whatever event carries it.
            'rfc',
            'secret',
            'token',
            'two_factor_recovery_codes',
            'two_factor_secret',
            // A phone number reaches a person directly: never log one, whatever event carries it.
            'whatsapp',
            // WhatsApp: a phone number reaches a person, and what Meta sends or asks for is a credential or a person's data.
            'app_secret',
            'components',
            'hub_verify_token',
            'mobile',
            'msisdn',
            'phone',
            'recipient_hash',
            'verify_token',
            'wa_id',
            // NOM-037: a person's home, marital status, free-text notes and the address they answered from.
            'action_plan',
            'confirmed_ip',
            'contact_phone',
            'description',
            'exterior_number',
            'heard',
            'home_address',
            'interior_number',
            'ip',
            'marital_status',
            'note',
            'notes',
            'owner_name',
            'refusal_reason',
            'responded_ip',
            'review_note',
            'risk_note',
            'special_needs',
            'street',
            'themes',
            'will_do',
            // NOM-037: that a person reported a severe traumatic event is health data.
            'traumatic_event',
            // Ley Silla: a person's footwear, discomfort, pain and the notes about their health are health data.
            'assessment_scores',
            'discomfort',
            'footwear',
            'health_note',
            'pain_level',
            'referral_note',
            // Compensación: what a person earns, and the salary base built from it, is never a log's business.
            'amount_cents',
            'daily_salary',
            'daily_salary_cents',
            'salary',
            'salary_cents',
            'sbc',
            // NOM-035: where a person was referred for a clinical assessment says something about their health.
            'institution',
            // NOM-035 Programa de intervención: what HR writes may name a person, so it never reaches a log.
            'analysis',
            'cancelled_reason',
            'follow_up_result',
            // NOM-035 complaints channel: what a person tells, who it is against, who they are, and the credentials of their case.
            'access_key',
            'body',
            'involved_text',
            'reference',
            'reporter_contact',
            'reporter_email',
            'reporter_name',
            'respondent_kind',
            'respondent_text',
            'ticket',
            // Registro de jornada, marks made without a connection: the list of tickets a phone keeps.
            'tickets',
            // NOM-035 policy and disclosure: the link of the page of the workers (a credential), a person's own link, the words of a
            // policy and the note of a paper acknowledgment never reach a log.
            'acknowledgment_note',
            'page_url',
            'personal_link',
            'policy_text',
            'sections',
            'worker_page_link',
            // Registro de jornada: the key of a person's linked device identifies it, and where a person stood when they
            // marked is personal data (criterio 3.4).
            'credential_id',
            'latitude',
            'longitude',
            'public_key',
            // ...and what the Marcar page sends: the signed assertion of the key, the position and the screen's code (a
            // credential while it lives; `q` is also a search, which may name a person). A stored token's hash too.
            'credential',
            'lat',
            'lng',
            'q',
            'token_hash',
            // Humi: what a person asks the assistant, and what it answers, is never a log's business.
            'assistant_message',
            'prompt',
            'user_message',
            // Vacaciones: why a request was turned down is written by a person, about a person.
            'rejection_reason',
            // Inicio de sesión único: the secret of a company's identity provider and what it hands back are credentials.
            'client_secret',
            'id_token',
            'access_token',
            'code_verifier',
            // Llave del dispositivo (plan B de las marcas sin conexión): the possession challenge, the signature, the pass and the
            // key's id are credentials of a person's phone.
            'challenge',
            'device_key_id',
            'pass',
            'signature',
            // Registro de jornada, marks made without a connection: the screen's code, the note of the person (it may speak of their
            // health) and the position in the integers the phone signs.
            'qr',
            'justification',
            'lat_e5',
            'lng_e5',
            // Avisos push: where a person's phone receives them (the address of its push service and its keys) identifies the phone.
            'endpoint',
            'p256dh',
            'auth',
            // Organización: identidad: a person's CURP and NSS identify them (the RFC is above), and so do their hashes.
            'curp',
            'nss',
            'curp_hash',
            'rfc_hash',
            'nss_hash',
        ];

        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), $sensitiveKeys, true)) {
                $data[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value);
            }
        }

        return $data;
    }
}
