<?php

use App\Models\Server;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('server.{serverId}', function ($user, $serverId) {
    return Server::where('id', $serverId)
        ->where('user_id', $user->id)
        ->exists();
});
