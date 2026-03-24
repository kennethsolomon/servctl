<?php

declare(strict_types=1);

use App\Models\Database;
use App\Models\Deployment;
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

Broadcast::channel('server.{serverId}.bootstrap', function ($user, $serverId) {
    return Server::where('id', $serverId)
        ->where('user_id', $user->id)
        ->exists();
});

Broadcast::channel('server.{serverId}.services', function ($user, $serverId) {
    return Server::where('id', $serverId)
        ->where('user_id', $user->id)
        ->exists();
});

Broadcast::channel('database.{databaseId}.import', function ($user, $databaseId) {
    return Database::where('id', $databaseId)
        ->where('user_id', $user->id)
        ->exists();
});

Broadcast::channel('deployment.{deploymentId}', function ($user, $deploymentId) {
    $deployment = Deployment::find($deploymentId);

    if (! $deployment) {
        return false;
    }

    return $deployment->site->user_id === $user->id;
});
