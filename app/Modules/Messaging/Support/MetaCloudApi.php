<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Support;

use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\OutboundMessage;
use App\Modules\Messaging\Data\SendOutcome;
use App\Modules\Messaging\Enums\TemplateButtonType;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Meta's Cloud API as both senders use it (the notices' gateway and the chat): the authenticated request, the body of a template,
 * and the answer to a send read as an outcome. Never throws for a provider failure.
 */
final class MetaCloudApi
{
    public function __construct(private readonly WhatsAppErrorMap $errors, private readonly TemplateRegistry $templates) {}

    public function request(): PendingRequest
    {
        return Http::timeout(config()->integer('whatsapp.timeout_seconds'))
            ->withToken(config()->string('whatsapp.access_token'))
            ->acceptJson();
    }

    /** An address of the API: the number's own (`/{phone_number_id}/messages`) or another node (`/{media_id}`). */
    public function url(string $path): string
    {
        return sprintf('%s/%s/%s', config()->string('whatsapp.base_url'), config()->string('whatsapp.api_version'), $path);
    }

    public function numberUrl(string $edge): string
    {
        return $this->url(config()->string('whatsapp.phone_number_id').'/'.$edge);
    }

    /** @param array<string, mixed> $payload */
    public function sendMessage(array $payload): SendOutcome
    {
        try {
            $response = $this->request()->asJson()->post($this->numberUrl('messages'), $payload);
        } catch (ConnectionException) {
            // It is not known whether the message left.
            return SendOutcome::failed(FailureCause::TimedOut);
        }

        if ($response->successful()) {
            $id = $response->json('messages.0.id');
            $waId = $response->json('contacts.0.wa_id');

            return is_string($id) && $id !== '' ? SendOutcome::accepted($id, is_string($waId) ? $waId : null) : SendOutcome::failed(FailureCause::ServerError);
        }

        return SendOutcome::failed($this->failure($response));
    }

    public function failure(Response $response): FailureCause
    {
        $code = $response->json('error.code');

        return $this->errors->fromResponse($response->status(), is_int($code) ? $code : null);
    }

    /** @return array<string, mixed> */
    public function templatePayload(OutboundMessage $message, string $to): array
    {
        return [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'template',
            'biz_opaque_callback_data' => $message->callbackData,
            'template' => [
                'name' => $message->template,
                'language' => ['code' => $message->language],
                'components' => $this->components($this->templates->get($message->template), $message),
            ],
        ];
    }

    /**
     * The components the definition declares: the header and the body with their named parameters, and the buttons that carry a
     * variable (at their own index). The token travels only in the button.
     *
     * @return list<array<string, mixed>>
     */
    private function components(TemplateDefinition|AuthenticationTemplate $template, OutboundMessage $message): array
    {
        // The code goes in the body and in the button that copies it; Meta's library text takes no named variables.
        if ($template instanceof AuthenticationTemplate) {
            $code = ['type' => 'text', 'text' => $message->bodyParameters[0] ?? throw new InvalidArgumentException('An authentication message carries its code.')];

            return [['type' => 'body', 'parameters' => [$code]], ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [$code]]];
        }

        $named = $template->namedParameters($message->bodyParameters);
        $parameter = fn (string $name): array => ['type' => 'text', 'parameter_name' => $name, 'text' => $named[$name]];
        $components = [];

        if ($template->headerVariable() !== null) {
            $components[] = ['type' => 'header', 'parameters' => [$parameter($template->headerVariable())]];
        }

        if ($named !== []) {
            $components[] = ['type' => 'body', 'parameters' => array_map($parameter, array_keys($named))];
        }

        foreach ($template->buttons as $index => $button) {
            if ($button->type === TemplateButtonType::Url && $button->variable) {
                $components[] = ['type' => 'button', 'sub_type' => 'url', 'index' => (string) $index, 'parameters' => [['type' => 'text', 'text' => $message->buttonSuffix]]];
            }
        }

        return $components;
    }
}
