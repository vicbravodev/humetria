<?php

declare(strict_types=1);

use App\Modules\Conversations\Actions\PurgeConversations;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Support\ConversationFiles;
use App\Modules\Messaging\Models\OptOut;
use App\Modules\Messaging\Support\RecipientHash;
use Database\Factories\Messaging\OptOutFactory;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

mutates(PurgeConversations::class, ConversationFiles::class);

beforeEach(function (): void {
    $this->travelTo('2027-03-15 12:00:00');
    config(['conversations.retention_months' => 12]);
    Storage::fake(config()->string('filesystems.conversation_files'));
});

/** A conversation whose last message was at `$at`, with two messages and a file in its folder. */
function conversationLastAt(string $at, array $attributes = []): Conversation
{
    $conversation = Conversation::factory()->create(['last_message_at' => $at, ...$attributes]);
    ConversationMessage::factory()->count(2)->for($conversation)->create();
    Storage::disk(config()->string('filesystems.conversation_files'))->put("{$conversation->id}/file.pdf", 'x');

    return $conversation;
}

it('deletes the conversations whose last message is 12 months old or more, with their messages and files (or none), and keeps the newer ones', function (): void {
    $older = conversationLastAt('2026-03-15 11:59:59');
    $exact = conversationLastAt('2026-03-15 12:00:00');
    $newer = conversationLastAt('2026-03-15 12:00:01');
    Conversation::factory()->create(['last_message_at' => '2026-01-01 00:00:00']);
    $chatOptOut = OptOutFactory::new()->chat()->createOne();
    $disk = Storage::disk(config()->string('filesystems.conversation_files'));
    Log::spy();

    expect(resolve(PurgeConversations::class)->handle())->toBe(['conversations' => 3, 'messages' => 4, 'kept' => 0])
        ->and(Conversation::query()->pluck('id')->all())->toBe([$newer->id])
        ->and(ConversationMessage::query()->where('conversation_id', $newer->id)->count())->toBe(2)
        ->and(ConversationMessage::query()->count())->toBe(2)
        ->and($disk->exists("{$older->id}/file.pdf"))->toBeFalse()
        ->and($disk->exists("{$exact->id}/file.pdf"))->toBeFalse()
        ->and($disk->exists("{$newer->id}/file.pdf"))->toBeTrue()
        // The STOP of a conversation is what keeps us from writing again: it outlives the conversation.
        ->and(OptOut::query()->whereKey($chatOptOut->id)->exists())->toBeTrue();
    Log::shouldHaveReceived('info')->with('conversations.purged', ['conversations' => 3, 'messages' => 4, 'kept' => 0])->once();
});

it('reads the retention from the configuration', function (): void {
    config(['conversations.retention_months' => 6]);
    conversationLastAt('2026-09-15 12:00:00');
    $newer = conversationLastAt('2026-09-15 12:00:01');

    expect(resolve(PurgeConversations::class)->handle()['conversations'])->toBe(1)
        ->and(Conversation::query()->pluck('id')->all())->toBe([$newer->id]);
});

it('keeps a conversation whose files the disk did not delete, purges the others and fails the run so it is seen and runs again', function (): void {
    $stuck = conversationLastAt('2026-01-01 00:00:00');
    $other = conversationLastAt('2026-01-02 00:00:00');
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('deleteDirectory')->with($stuck->id)->andReturnFalse();
    $disk->shouldReceive('deleteDirectory')->with($other->id)->andReturnTrue();
    Storage::shouldReceive('disk')->with(config()->string('filesystems.conversation_files'))->andReturn($disk);

    expect(resolve(PurgeConversations::class)->handle())->toBe(['conversations' => 1, 'messages' => 2, 'kept' => 1])
        ->and(Conversation::query()->pluck('id')->all())->toBe([$stuck->id])
        ->and(ConversationMessage::query()->where('conversation_id', $stuck->id)->count())->toBe(2);

    $this->artisan('conversations:purge')->assertFailed();
});

it('keeps a due conversation that got a message while the purge ran: it checks again under the lock', function (): void {
    $first = conversationLastAt('2026-01-01 00:00:00');
    $second = conversationLastAt('2026-01-02 00:00:00');
    $touched = [];
    $disk = Mockery::mock(Filesystem::class);
    // Whichever goes first, the other one gets a message before its turn.
    $disk->shouldReceive('deleteDirectory')->andReturnUsing(function (string $id) use ($first, $second, &$touched): bool {
        $touched[] = $id;
        Conversation::query()->whereKey($id === $first->id ? $second->id : $first->id)->update(['last_message_at' => now()]);

        return true;
    });
    Storage::shouldReceive('disk')->with(config()->string('filesystems.conversation_files'))->andReturn($disk);

    expect(resolve(PurgeConversations::class)->handle())->toBe(['conversations' => 1, 'messages' => 2, 'kept' => 0])
        ->and($touched)->toHaveCount(1)
        ->and(Conversation::query()->count())->toBe(1)
        ->and(ConversationMessage::query()->count())->toBe(2);
});

it('says from the console how many conversations went, and succeeds when every file went', function (): void {
    conversationLastAt('2026-01-01 00:00:00');

    $this->artisan('conversations:purge')->expectsOutputToContain('Conversaciones borradas: 1; mensajes: 2')->assertSuccessful();
});

it('purges at 03:35 display time, once and without overlapping', function (): void {
    $event = collect(app(Schedule::class)->events())->sole(fn (Event $event): bool => str_contains($event->command ?? '', 'conversations:purge'));

    expect($event->expression)->toBe('35 3 * * *')
        ->and($event->timezone)->toBe('America/Mexico_City')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('deletes the conversation of a phone, with its messages and files, from messaging:forget, and keeps its STOP', function (): void {
    config(['messaging.recipient_keys' => [1 => base64_encode('a-key')]]);
    $forgotten = conversationLastAt('2027-03-01 00:00:00', ['phone' => '+528186875767']);
    $other = conversationLastAt('2027-03-01 00:00:00');
    $chatOptOut = OptOutFactory::new()->chat()->createOne(['recipient_hash' => (new RecipientHash)->current('+528186875767')['hash']]);
    $disk = Storage::disk(config()->string('filesystems.conversation_files'));

    $this->artisan('messaging:forget')->expectsQuestion('Teléfono de la persona', '81 8687 5767')->expectsOutputToContain('Mensajes borrados: 2')->assertSuccessful();

    expect(Conversation::query()->pluck('id')->all())->toBe([$other->id])
        ->and(ConversationMessage::query()->count())->toBe(2)
        ->and($disk->exists("{$forgotten->id}/file.pdf"))->toBeFalse()
        ->and($disk->exists("{$other->id}/file.pdf"))->toBeTrue()
        ->and(OptOut::query()->whereKey($chatOptOut->id)->exists())->toBeTrue();
});

it('never purges before 12 full months on a leap day: from 2028-02-29 the cut is 2027-02-28', function (): void {
    $this->travelTo('2028-02-29 12:00:00');
    $due = conversationLastAt('2027-02-28 12:00:00');
    $kept = conversationLastAt('2027-03-01 12:00:00');

    expect(resolve(PurgeConversations::class)->handle()['conversations'])->toBe(1)
        ->and(Conversation::query()->pluck('id')->all())->toBe([$kept->id])
        ->and(Conversation::query()->whereKey($due->id)->exists())->toBeFalse();
});

/** A disk the files went to before `CONVERSATION_FILES_DISK` changed: still configured, so its files can go. */
function formerDisk(string $name = 'former'): Filesystem
{
    config(["filesystems.disks.{$name}" => ['driver' => 'local', 'root' => storage_path("framework/testing/disks/{$name}")]]);

    return Storage::fake($name);
}

it('deletes the folder on every disk its messages kept files on, besides the configured one', function (): void {
    $former = formerDisk();
    $conversation = conversationLastAt('2026-01-01 00:00:00');
    ConversationMessage::factory()->for($conversation)->create(['file_disk' => 'former', 'file_path' => "{$conversation->id}/old.pdf"]);
    $former->put("{$conversation->id}/old.pdf", 'x');

    expect(resolve(PurgeConversations::class)->handle())->toBe(['conversations' => 1, 'messages' => 3, 'kept' => 0])
        ->and($former->exists("{$conversation->id}/old.pdf"))->toBeFalse()
        ->and(Storage::disk(config()->string('filesystems.conversation_files'))->exists("{$conversation->id}/file.pdf"))->toBeFalse();
});

it('keeps a conversation with files on a disk no longer configured, and purges the others', function (): void {
    $stuck = conversationLastAt('2026-01-01 00:00:00');
    ConversationMessage::factory()->for($stuck)->create(['file_disk' => 'gone', 'file_path' => "{$stuck->id}/old.pdf"]);
    $other = conversationLastAt('2026-01-02 00:00:00');

    expect(resolve(PurgeConversations::class)->handle())->toBe(['conversations' => 1, 'messages' => 2, 'kept' => 1])
        ->and(Conversation::query()->pluck('id')->all())->toBe([$stuck->id])
        ->and(Conversation::query()->whereKey($other->id)->exists())->toBeFalse();
});

it('forgets the files of a phone on every disk its messages kept them on', function (): void {
    config(['messaging.recipient_keys' => [1 => base64_encode('a-key')]]);
    $former = formerDisk();
    $forgotten = conversationLastAt('2027-03-01 00:00:00', ['phone' => '+528186875767']);
    ConversationMessage::factory()->for($forgotten)->create(['file_disk' => 'former', 'file_path' => "{$forgotten->id}/old.pdf"]);
    $former->put("{$forgotten->id}/old.pdf", 'x');

    $this->artisan('messaging:forget')->expectsQuestion('Teléfono de la persona', '81 8687 5767')->expectsOutputToContain('Mensajes borrados: 3')->assertSuccessful();

    expect(Conversation::query()->count())->toBe(0)
        ->and($former->exists("{$forgotten->id}/old.pdf"))->toBeFalse();
});
