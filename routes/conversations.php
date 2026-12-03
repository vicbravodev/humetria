<?php

declare(strict_types=1);

use App\Modules\Conversations\Http\Controllers\ConversationController;
use App\Modules\Conversations\Http\Controllers\ConversationMessageController;
use Illuminate\Support\Facades\Route;

// The WhatsApp chats of the staff with whoever asked for a demo: superadmin and support (attend-conversations); anyone else, 404.
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('admin/conversations', [ConversationController::class, 'index'])->name('conversations.index');
    Route::post('admin/conversations', [ConversationController::class, 'start'])->name('conversations.start');
    // «Mis avisos»: how whoever attends hears of a new message.
    Route::put('admin/conversations/notices', [ConversationController::class, 'notices'])->name('conversations.notices');
    // A stable address of one conversation (the team's notices link to it): it opens on the screen.
    Route::get('admin/conversations/{conversation}', [ConversationController::class, 'open'])->whereUuid('conversation')->name('conversations.open');
    Route::post('admin/conversations/{conversation}/read', [ConversationController::class, 'read'])->whereUuid('conversation')->name('conversations.read');
    Route::post('admin/conversations/{conversation}/resume', [ConversationController::class, 'resume'])->whereUuid('conversation')->name('conversations.resume');
    Route::post('admin/conversations/{conversation}/reply', [ConversationMessageController::class, 'reply'])->whereUuid('conversation')->name('conversations.reply');
    Route::post('admin/conversations/{conversation}/attach', [ConversationMessageController::class, 'attach'])->whereUuid('conversation')->name('conversations.attach');
    Route::post('admin/conversations/messages/{message}/retry', [ConversationMessageController::class, 'retry'])->whereUuid('message')->name('conversations.retry');
    Route::get('admin/conversations/messages/{message}/file', [ConversationMessageController::class, 'file'])->whereUuid('message')->name('conversations.file');
});
