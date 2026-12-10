<?php

use App\Http\Controllers\Messaging\AttachmentController;
use App\Http\Controllers\Messaging\ConversationController;
use App\Http\Controllers\Messaging\GroupController;
use App\Http\Controllers\Messaging\InboxController;
use App\Http\Controllers\Messaging\MessageController;
use Illuminate\Support\Facades\Route;

// Mensajería: chats directos, grupos e hilos por cliente. La página es /mensajes; el resto es la API JSON que usa la interfaz.
// Cada endpoint vuelve a autorizar el acceso a la conversación (ver Conversation::isAccessibleBy).
// OJO: cada throttle lleva su propio prefijo; sin él todas las rutas comparten un mismo contador por usuario.
Route::middleware(['auth', 'can:messages.use'])->prefix('/mensajes')->name('messages.')->group(function () {
    Route::get('/', [InboxController::class, 'page'])->name('index');

    Route::prefix('/api')->group(function () {
        Route::get('/conversaciones', [InboxController::class, 'index'])->name('conversations');
        Route::get('/no-leidos', [InboxController::class, 'unread'])->name('unread');
        Route::post('/directa', [ConversationController::class, 'direct'])->name('direct');
        Route::post('/hilos', [ConversationController::class, 'thread'])->name('thread');
        Route::get('/conversaciones/{conversation}', [ConversationController::class, 'show'])->name('show');
        Route::post('/conversaciones/{conversation}/leer', [ConversationController::class, 'read'])->name('read');
        Route::post('/conversaciones/{conversation}/mensajes', [MessageController::class, 'store'])
            ->middleware('throttle:30,1,msg-send')->name('send');
        Route::post('/conversaciones/{conversation}/escribiendo', [MessageController::class, 'typing'])
            ->middleware('throttle:40,1,msg-typing')->name('typing');
        Route::put('/mensajes/{message}', [MessageController::class, 'update'])->middleware('throttle:60,1,msg-update')->name('update');
        Route::delete('/mensajes/{message}', [MessageController::class, 'destroy'])->middleware('throttle:60,1,msg-delete')->name('destroy');
        Route::put('/mensajes/{message}/reaccion', [MessageController::class, 'react'])->middleware('throttle:60,1,msg-react')->name('react');
        Route::get('/adjuntos/{attachment}', AttachmentController::class)->name('attachment');

        Route::get('/companeros', [InboxController::class, 'teammates'])->name('teammates');
        Route::middleware('throttle:30,1,msg-group')->prefix('/grupos')->name('groups.')->group(function () {
            Route::post('/', [GroupController::class, 'store'])->name('store');
            Route::put('/{conversation}', [GroupController::class, 'update'])->name('update');
            Route::post('/{conversation}/miembros', [GroupController::class, 'addMembers'])->name('members.add');
            Route::delete('/{conversation}/miembros/{user}', [GroupController::class, 'removeMember'])->whereNumber('user')->name('members.remove');
            Route::post('/{conversation}/salir', [GroupController::class, 'leave'])->name('leave');
        });
    });
});
