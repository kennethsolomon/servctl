<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Services\SshService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use phpseclib3\Net\SFTP;

final class FileController extends Controller
{
    public function __construct(
        private readonly SshService $sshService,
    ) {}

    public function list(Request $request, Project $project, Site $site): JsonResponse
    {
        $this->authorize('view', $site);

        $validated = $request->validate([
            'path' => ['required', 'string', 'max:1000'],
        ]);

        $basePath = $this->siteBasePath($site);
        $path = $this->resolveSafePath((string) $validated['path'], $basePath);

        if ($path === null) {
            return response()->json(['error' => 'Invalid path.'], 403);
        }

        $sftp = $this->connectSftp($site);

        if ($sftp === null) {
            return response()->json(['error' => 'Could not connect to server.'], 502);
        }

        try {
            $rawList = $sftp->rawlist($path);

            if ($rawList === false) {
                return response()->json(['error' => 'Directory not found.'], 404);
            }

            $entries = [];

            foreach ($rawList as $name => $stat) {
                if ($name === '.' || $name === '..') {
                    continue;
                }

                $isDir = ($stat['type'] ?? 0) === 2;

                $entries[] = [
                    'name' => $name,
                    'type' => $isDir ? 'dir' : 'file',
                    'size' => $isDir ? null : ($stat['size'] ?? 0),
                    'modified_at' => isset($stat['mtime']) ? date('Y-m-d H:i:s', (int) $stat['mtime']) : null,
                    'permissions' => isset($stat['permissions']) ? substr(decoct((int) $stat['permissions']), -4) : null,
                ];
            }

            usort($entries, static function (array $a, array $b): int {
                if ($a['type'] !== $b['type']) {
                    return $a['type'] === 'dir' ? -1 : 1;
                }

                return strcasecmp((string) $a['name'], (string) $b['name']);
            });

            return response()->json(['entries' => array_slice($entries, 0, 500)]);
        } finally {
            $sftp->disconnect();
        }
    }

    public function read(Request $request, Project $project, Site $site): JsonResponse
    {
        $this->authorize('view', $site);

        $validated = $request->validate([
            'path' => ['required', 'string', 'max:1000'],
        ]);

        $basePath = $this->siteBasePath($site);
        $path = $this->resolveSafePath((string) $validated['path'], $basePath);

        if ($path === null) {
            return response()->json(['error' => 'Invalid path.'], 403);
        }

        $sftp = $this->connectSftp($site);

        if ($sftp === null) {
            return response()->json(['error' => 'Could not connect to server.'], 502);
        }

        try {
            $stat = $sftp->stat($path);

            if ($stat === false) {
                return response()->json(['error' => 'File not found.'], 404);
            }

            $size = $stat['size'] ?? 0;

            if ($size > 1_048_576) {
                return response()->json([
                    'binary' => true,
                    'size' => $size,
                    'error' => 'File too large to edit (max 1MB). Download instead.',
                ]);
            }

            $content = $sftp->get($path);

            if (! is_string($content)) {
                return response()->json(['error' => 'Could not read file.'], 500);
            }

            $isBinary = ! mb_check_encoding($content, 'UTF-8') || str_contains($content, "\x00");

            if ($isBinary) {
                return response()->json([
                    'binary' => true,
                    'size' => $size,
                ]);
            }

            return response()->json([
                'content' => $content,
                'size' => $size,
                'binary' => false,
            ]);
        } finally {
            $sftp->disconnect();
        }
    }

    public function write(Request $request, Project $project, Site $site): JsonResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validate([
            'path' => ['required', 'string', 'max:1000'],
            'content' => ['required', 'string'],
        ]);

        $basePath = $this->siteBasePath($site);
        $path = $this->resolveSafePath((string) $validated['path'], $basePath);

        if ($path === null) {
            return response()->json(['error' => 'Invalid path.'], 403);
        }

        $sftp = $this->connectSftp($site);

        if ($sftp === null) {
            return response()->json(['error' => 'Could not connect to server.'], 502);
        }

        try {
            $result = $sftp->put($path, (string) $validated['content']);

            if ($result === false) {
                return response()->json(['error' => 'Could not write file.'], 500);
            }

            return response()->json([
                'success' => true,
                'size' => strlen((string) $validated['content']),
            ]);
        } finally {
            $sftp->disconnect();
        }
    }

    public function upload(Request $request, Project $project, Site $site): JsonResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:51200'],
            'path' => ['required', 'string', 'max:1000'],
        ]);

        $basePath = $this->siteBasePath($site);
        $destDir = $this->resolveSafePath((string) $validated['path'], $basePath);

        if ($destDir === null) {
            return response()->json(['error' => 'Invalid path.'], 403);
        }

        $file = $request->file('file');

        if ($file === null || is_array($file)) {
            return response()->json(['error' => 'Invalid file.'], 422);
        }

        $destPath = rtrim($destDir, '/').'/'.$file->getClientOriginalName();

        $sftp = $this->connectSftp($site);

        if ($sftp === null) {
            return response()->json(['error' => 'Could not connect to server.'], 502);
        }

        try {
            $result = $sftp->put($destPath, $file->getContent());

            if ($result === false) {
                return response()->json(['error' => 'Could not upload file.'], 500);
            }

            return response()->json([
                'success' => true,
                'name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
            ]);
        } finally {
            $sftp->disconnect();
        }
    }

    public function delete(Request $request, Project $project, Site $site): JsonResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validate([
            'path' => ['required', 'string', 'max:1000'],
        ]);

        $basePath = $this->siteBasePath($site);
        $path = $this->resolveSafePath((string) $validated['path'], $basePath);

        if ($path === null) {
            return response()->json(['error' => 'Invalid path.'], 403);
        }

        if ($path === $basePath || $path === rtrim($basePath, '/')) {
            return response()->json(['error' => 'Cannot delete site root.'], 403);
        }

        $sftp = $this->connectSftp($site);

        if ($sftp === null) {
            return response()->json(['error' => 'Could not connect to server.'], 502);
        }

        try {
            $stat = $sftp->stat($path);

            if ($stat === false) {
                return response()->json(['error' => 'Path not found.'], 404);
            }

            $isDir = ($stat['type'] ?? 0) === 2;

            if ($isDir) {
                $result = $sftp->rmdir($path);
            } else {
                $result = $sftp->delete($path);
            }

            if ($result === false) {
                return response()->json(['error' => 'Could not delete. Directory may not be empty.'], 500);
            }

            return response()->json(['success' => true]);
        } finally {
            $sftp->disconnect();
        }
    }

    public function createDirectory(Request $request, Project $project, Site $site): JsonResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validate([
            'path' => ['required', 'string', 'max:1000'],
            'name' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9._\-]+$/'],
        ]);

        $basePath = $this->siteBasePath($site);
        $parentPath = $this->resolveSafePath((string) $validated['path'], $basePath);

        if ($parentPath === null) {
            return response()->json(['error' => 'Invalid path.'], 403);
        }

        $newPath = rtrim($parentPath, '/').'/'.$validated['name'];

        $sftp = $this->connectSftp($site);

        if ($sftp === null) {
            return response()->json(['error' => 'Could not connect to server.'], 502);
        }

        try {
            $result = $sftp->mkdir($newPath);

            if ($result === false) {
                return response()->json(['error' => 'Could not create directory.'], 500);
            }

            return response()->json(['success' => true]);
        } finally {
            $sftp->disconnect();
        }
    }

    public function rename(Request $request, Project $project, Site $site): JsonResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validate([
            'old_path' => ['required', 'string', 'max:1000'],
            'new_name' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9._\-]+$/'],
        ]);

        $basePath = $this->siteBasePath($site);
        $oldPath = $this->resolveSafePath((string) $validated['old_path'], $basePath);

        if ($oldPath === null) {
            return response()->json(['error' => 'Invalid path.'], 403);
        }

        $parentDir = dirname($oldPath);
        $newPath = $parentDir.'/'.$validated['new_name'];

        $sftp = $this->connectSftp($site);

        if ($sftp === null) {
            return response()->json(['error' => 'Could not connect to server.'], 502);
        }

        try {
            $result = $sftp->rename($oldPath, $newPath);

            if ($result === false) {
                return response()->json(['error' => 'Could not rename.'], 500);
            }

            return response()->json(['success' => true]);
        } finally {
            $sftp->disconnect();
        }
    }

    public function download(Request $request, Project $project, Site $site): JsonResponse|HttpResponse
    {
        $this->authorize('view', $site);

        $validated = $request->validate([
            'path' => ['required', 'string', 'max:1000'],
        ]);

        $basePath = $this->siteBasePath($site);
        $path = $this->resolveSafePath((string) $validated['path'], $basePath);

        if ($path === null) {
            return response()->json(['error' => 'Invalid path.'], 403);
        }

        $sftp = $this->connectSftp($site);

        if ($sftp === null) {
            return response()->json(['error' => 'Could not connect to server.'], 502);
        }

        try {
            $content = $sftp->get($path);

            if (! is_string($content)) {
                return response()->json(['error' => 'Could not read file.'], 404);
            }

            $filename = basename($path);

            return response($content)
                ->header('Content-Type', 'application/octet-stream')
                ->header('Content-Disposition', 'attachment; filename="'.$filename.'"')
                ->header('Content-Length', (string) strlen($content));
        } finally {
            $sftp->disconnect();
        }
    }

    private function siteBasePath(Site $site): string
    {
        /** @var string $basePath */
        $basePath = config('servctl.deploy_path', '/home/deploy');

        return "{$basePath}/{$site->domain}";
    }

    private function connectSftp(Site $site): ?SFTP
    {
        /** @var Server $server */
        $server = $site->server;

        return $this->sshService->connectSftp($server, 15);
    }

    private function resolveSafePath(string $userPath, string $basePath): ?string
    {
        $normalized = '/'.ltrim($userPath, '/');

        $parts = explode('/', $normalized);
        $resolved = [];

        foreach ($parts as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }

            if ($part === '..') {
                array_pop($resolved);

                continue;
            }

            $resolved[] = $part;
        }

        $resolvedPath = '/'.implode('/', $resolved);

        if (! str_starts_with($resolvedPath, $basePath)) {
            return null;
        }

        return $resolvedPath;
    }
}
