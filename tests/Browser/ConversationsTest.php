<?php

declare(strict_types=1);

use App\Modules\Conversations\Enums\DownloadStatus;
use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Support\FakeWhatsAppChat;
use Illuminate\Support\Facades\Storage;

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

it('shows the empty screen, with the way to start a conversation', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();

    visitPage('conversations/index', '/admin/conversations')
        ->assertSee('Conversaciones')
        ->assertSee('Aún no hay conversaciones');
});

it('shows a conversation open, its messages, a photo the person sent and the box to answer', function (bool $dark, bool $mobile): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    Storage::fake('local');
    signInAsSuperadmin();
    $conversation = Conversation::factory()->create([
        'contact_name' => 'Ana López', 'company' => 'Industrias Ejemplo', 'phone' => '+528112345678',
        'last_inbound_at' => now()->subHour(), 'last_message_at' => now()->subHour(), 'awaiting_reply' => true,
    ]);
    ConversationMessage::factory()->for($conversation)->create([
        'direction' => MessageDirection::Outbound, 'type' => MessageType::Template, 'template' => 'demo_followup_v1', 'body' => null,
        'status' => MessageStatus::Read, 'occurred_at' => now()->subHours(2),
    ]);
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    imagepng($image);
    Storage::disk('local')->put($conversation->id.'/photo', (string) ob_get_clean());
    ConversationMessage::factory()->for($conversation)->create([
        'type' => MessageType::Image, 'body' => 'Así está la planta.', 'file_disk' => 'local', 'file_path' => $conversation->id.'/photo',
        'file_name' => 'planta.png', 'file_mime' => 'image/png', 'download_status' => DownloadStatus::Downloaded, 'occurred_at' => now()->subHour(),
    ]);

    visitPage('conversations/index', "/admin/conversations?c={$conversation->id}", $dark, $mobile)
        ->assertSee('Industrias Ejemplo')
        ->assertSee('Así está la planta.')
        ->assertSee('recibimos tu solicitud de demo de Humetría para Industrias Ejemplo')
        ->assertSee('Ventana abierta')
        ->assertSee('Enviar mensaje');
})->with($looks);
